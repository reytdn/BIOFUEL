/* BioLoop admin - User Management page.
   Reads everything from api/admin/users.php and refreshes every few seconds, so a new access request or
   password request shows up without reloading. Changes go to api/admin/user_action.php. */
(() => {
  'use strict';

  const API = '../api/admin/';
  const REFRESH_MS = Number(document.querySelector('meta[name="refresh-ms"]')?.content) || 3000;

  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const n = (v) => Number(v).toLocaleString('en-US');
  const stamp = (s) => {
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  };
  const day = (s) => {
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  };
  const roleName = (l) => ({ admin: 'Admin', operator: 'Operator', adviser: 'Adviser', donor: 'Donor' }[l] || l);

  const S = { tab: 'requests', data: null, json: '', q: '', role: '', status: '' };

  /* ---------- AJAX ---------- */
  async function api(path, { params = {}, body, background = false } = {}) {
    const url = new URL(API + path, window.location.href);
    for (const [k, v] of Object.entries(params)) if (v !== '') url.searchParams.set(k, v);
    const headers = {};
    if (background) headers['X-Live'] = '1';   // background refresh: doesn't reset the idle logout
    if (body) {
      headers['Content-Type'] = 'application/json';
      headers['X-CSRF-Token'] = document.querySelector('meta[name="csrf-token"]')?.content || '';
    }
    const res = await fetch(url, { method: body ? 'POST' : 'GET', headers, cache: 'no-store', body: body ? JSON.stringify(body) : undefined });
    if (res.status === 401) { window.location.href = '../login.php?role=admin'; throw new Error('Session expired.'); }
    let data = null;
    try { data = await res.json(); } catch (_) { /* not JSON */ }
    if (!res.ok || !data) throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
    return data;
  }
  const toast = (m) => (window.BioLoop ? window.BioLoop.toast(m) : null);

  /* ---------- Loading ---------- */
  let seq = 0;
  async function load(background = false) {
    const my = ++seq;
    try {
      const data = await api('users.php', { params: { q: S.q, role: S.role, status: S.status }, background });
      if (my !== seq) return;
      $('#errorBanner').hidden = true;
      const json = JSON.stringify(data);
      if (json !== S.json) { S.json = json; S.data = data; render(); }
    } catch (e) {
      if (my !== seq) return;
      if (!background || !S.data) { $('#errorBanner').textContent = e.message; $('#errorBanner').hidden = false; }
    }
  }

  /* ---------- Rendering ---------- */
  const rolePill = (l) => `<span class="role ${esc(l)}">${esc(roleName(l))}</span>`;
  const avatar = (p) => `<span class="ava">${esc(p.initials)}</span>`;

  function render() {
    const d = S.data;
    const s = d.summary;

    $('#stTotal').textContent = n(s.total);
    $('#stTotalNote').textContent = ['admin', 'operator', 'adviser', 'donor'].map((l) => `${s.by_role[l].total} ${l}`).join(' · ');
    $('#stReq').textContent = n(s.pending_requests);
    $('#stReset').textContent = n(s.pending_resets);
    $('#stAttn').textContent = n(s.locked + s.inactive);
    $('#stAttnNote').textContent = `${n(s.locked)} locked · ${n(s.inactive)} inactive`;

    const setCount = (id, v) => { const el = $(id); el.hidden = !v; el.textContent = v; };
    setCount('#cReq', s.pending_requests);
    setCount('#cReset', s.pending_resets);

    renderRequests();
    renderResets();
    renderAccounts();
    renderActivity();
  }

  function renderRequests() {
    const r = S.data.requests;
    $('#reqList').innerHTML = r.pending.map((x) => `
      <li class="um-item">
        ${avatar(x)}
        <span class="um-main"><b>${esc(x.full_name)}</b><small>${esc(x.email)} &bull; ${esc(x.affiliation)}${x.contact ? ' &bull; ' + esc(x.contact) : ''} &bull; requested ${esc(stamp(x.created_at))}</small></span>
        ${rolePill(x.level)}
        <span class="um-btns">
          <button class="mini solid" type="button" data-approve="${x.id}">Approve</button>
          <button class="mini danger" type="button" data-reject="${x.id}">Reject</button>
        </span>
      </li>`).join('') || '<li class="empty">No access requests waiting. New ones appear here as soon as someone submits the form.</li>';

    $('#reqRecent').innerHTML = r.recent.map((x) => `
      <li class="um-item">
        <span class="um-main"><b>${esc(x.full_name)}</b><small>${esc(x.email)} &bull; ${esc(roleName(x.level))} &bull; ${esc(stamp(x.reviewed_at))}${x.reviewed_by ? ' by ' + esc(x.reviewed_by) : ''}${x.account_code ? ' &bull; ' + esc(x.account_code) : ''}</small></span>
        <span class="status ${x.status === 'approved' ? 'ok' : 'bad'}">${x.status === 'approved' ? 'Approved' : 'Rejected'}</span>
      </li>`).join('') || '<li class="empty">Nothing yet.</li>';
  }

  function renderResets() {
    const r = S.data.resets;
    $('#resetList').innerHTML = r.pending.map((x) => `
      <li class="um-item">
        ${avatar(x)}
        <span class="um-main"><b>${esc(x.full_name)}</b><small>${esc(x.code)} &bull; ${esc(x.email)} &bull; requested ${esc(stamp(x.created_at))}</small></span>
        ${rolePill(x.level)}
        <span class="um-btns">
          <button class="mini solid" type="button" data-reset="${x.account_id}">Reset password</button>
          <button class="mini" type="button" data-dismiss="${x.id}">Dismiss</button>
        </span>
      </li>`).join('') || '<li class="empty">No password requests waiting.</li>';

    $('#resetRecent').innerHTML = r.recent.map((x) => `
      <li class="um-item">
        <span class="um-main"><b>${esc(x.full_name)}</b><small>${esc(x.code)} &bull; ${esc(stamp(x.completed_at))}${x.handled_by ? ' by ' + esc(x.handled_by) : ''}</small></span>
        <span class="status ${x.status === 'done' ? 'ok' : 'muted'}">${x.status === 'done' ? 'Reset' : 'Dismissed'}</span>
      </li>`).join('') || '<li class="empty">Nothing yet.</li>';
  }

  function statusPills(a) {
    const out = [];
    out.push(a.active ? '<span class="status ok">Active</span>' : '<span class="status muted">Inactive</span>');
    if (a.locked) out.push('<span class="status bad">Locked</span>');
    if (a.unverified) out.push('<span class="status warn">Not yet verified</span>');
    if (a.must_change) out.push('<span class="status warn">Must change password</span>');
    return out.join(' ');
  }

  function renderAccounts() {
    const a = S.data.accounts;
    $('#acctCount').textContent = a.matched > a.rows.length ? `Showing ${n(a.rows.length)} of ${n(a.matched)}. Narrow the search.` : `${n(a.matched)} account${a.matched === 1 ? '' : 's'}`;
    $('#acctRows').innerHTML = a.rows.map((x) => `
      <tr>
        <td><span class="who">${avatar(x)}<span><b>${esc(x.full_name)}${x.id === S.data.me ? ' <em>(you)</em>' : ''}</b><small>${esc(x.code)} &bull; ${esc(x.email)}</small></span></span></td>
        <td>${rolePill(x.level)}</td>
        <td>${esc(x.affiliation)}${x.contact ? `<br><small class="muted-cell">${esc(x.contact)}</small>` : ''}</td>
        <td>${statusPills(x)}</td>
        <td class="muted-cell">${x.last_login_at ? esc(stamp(x.last_login_at)) : 'Never'}</td>
        <td><button class="mini" type="button" data-manage="${x.id}">Manage</button></td>
      </tr>`).join('') || `<tr><td colspan="6" class="empty">${S.q || S.role || S.status ? 'No account matches your filters.' : 'No accounts yet.'}</td></tr>`;
  }

  const EVENT_TEXT = {
    account_created: 'Account created', request_approved: 'Access request approved', request_rejected: 'Access request rejected',
    password_reset: 'Password reset by an admin', password_changed: 'Password changed', reset_dismissed: 'Password request dismissed',
    deactivated: 'Account deactivated', reactivated: 'Account reactivated', unlocked: 'Account unlocked', profile_updated: 'Account updated',
  };

  function renderActivity() {
    $('#activityList').innerHTML = S.data.activity.map((e) => {
      const who = e.account_name ? `${esc(e.account_name)} (${esc(e.account_code)})` : '';
      const by = e.actor_name ? `by ${esc(e.actor_name)}` : '';
      const bits = [who, e.detail ? esc(e.detail) : '', by, esc(stamp(e.created_at))].filter(Boolean).join(' &bull; ');
      return `<li class="um-item"><span class="um-main"><b>${esc(EVENT_TEXT[e.type] || e.type)}</b><small>${bits}</small></span></li>`;
    }).join('') || '<li class="empty">No activity recorded yet.</li>';
  }

  /* ---------- Tabs ---------- */
  function setTab(tab) {
    S.tab = tab;
    $$('#tabs button').forEach((b) => b.setAttribute('aria-selected', String(b.dataset.tab === tab)));
    ['requests', 'resets', 'accounts', 'activity'].forEach((t) => { $('#panel-' + t).hidden = t !== tab; });
  }
  $('#tabs').addEventListener('click', (e) => { const b = e.target.closest('[data-tab]'); if (b) setTab(b.dataset.tab); });

  /* ---------- Dialog ---------- */
  let lastFocus = null;
  function openDialog(html, onSubmit) {
    if ($('#umModal').hidden) lastFocus = document.activeElement;
    const dlg = $('#umDialog');
    dlg.innerHTML = html;
    $('#umModal').hidden = false;
    const form = $('form[data-main]', dlg);
    const err = $('.form-error', dlg);
    const first = $('input, select, button', dlg);
    if (first) first.focus();
    $$('[data-close]', dlg).forEach((b) => b.addEventListener('click', closeDialog));
    if (form && onSubmit) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submit = $('[type="submit"]', form);
        submit.disabled = true;
        if (err) err.hidden = true;
        try { await onSubmit(new FormData(form), form); }
        catch (ex) { if (err) { err.textContent = ex.message; err.hidden = false; } submit.disabled = false; }
      });
    }
    return dlg;
  }
  function closeDialog() {
    $('#umModal').hidden = true;
    $('#umDialog').innerHTML = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  $('#umModal').addEventListener('mousedown', (e) => { if (e.target.id === 'umModal') closeDialog(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('#umModal').hidden) closeDialog(); });

  async function act(body) {
    const res = await api('user_action.php', { body });
    toast(res.message);
    await load();
    return res;
  }

  function confirmDialog(title, text, label, run, danger = true) {
    openDialog(`
      <h2 id="umDialogTitle">${esc(title)}</h2>
      <p class="hint">${esc(text)}</p>
      <form data-main>
        <p class="form-error" role="alert" hidden></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Back</button><button type="submit" class="pill ${danger ? 'danger' : 'solid'}">${esc(label)}</button></div>
      </form>`, async () => { await run(); });
  }

  /* One-time password screen (after a reset or when an account is created) */
  function passwordDialog(title, intro, res) {
    openDialog(`
      <h2 id="umDialogTitle">${esc(title)}</h2>
      <p class="hint">${esc(intro)}</p>
      <div class="temp-box">
        <span class="temp-label">${esc(res.name)} &bull; ${esc(res.code)}</span>
        <div class="temp-row"><code id="tempPw">${esc(res.temp_password)}</code><button type="button" class="pill" id="copyPw">Copy</button></div>
      </div>
      <p class="hint warn-text">This password is shown only once. It cannot be looked up later; reset again if it is lost.</p>
      <div class="dlg-actions"><button type="button" class="pill solid" data-close>Done</button></div>`);
    $('#copyPw').addEventListener('click', async () => {
      const text = res.temp_password;
      try { await navigator.clipboard.writeText(text); }
      catch (_) { const t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
      $('#copyPw').textContent = 'Copied';
    });
  }

  /* ---------- Manage account ---------- */
  const suffixOptions = (sel) => ['<option value="">None</option>'].concat(S.data.suffixes.map((s) => `<option value="${esc(s)}" ${s === sel ? 'selected' : ''}>${esc(s)}</option>`)).join('');
  const GROUPS = [['individual', 'Individuals'], ['school', 'Schools'], ['restaurant', 'Restaurants'], ['stall', 'Stalls'], [null, 'Other']];
  function affOptions(level, sel) {
    const option = (a) => `<option value="${a.id}" ${a.id === sel ? 'selected' : ''}>${esc(a.name)}</option>`;
    const list = S.data.affiliations[level];
    if (level !== 'donor') return list.map(option).join('');
    return GROUPS.map(([key, label]) => {
      const items = list.filter((a) => (a.category || null) === key);
      return items.length ? `<optgroup label="${label}">${items.map(option).join('')}</optgroup>` : '';
    }).join('');
  }
  const isIndividual = (id) => S.data.affiliations.donor.some((a) => a.category === 'individual' && a.id === Number(id));
  const contactField = (id, value) => `<div class="field" id="${id}Wrap"><label for="${id}">Contact number</label><input id="${id}" name="contact_number" type="tel" maxlength="20" placeholder="0917 123 4567" value="${esc(value)}"></div>`;

  function manageDialog(a) {
    const me = a.id === S.data.me;
    openDialog(`
      <h2 id="umDialogTitle">${esc(a.full_name)}</h2>
      <p class="hint">${esc(a.code)} &bull; ${esc(roleName(a.level))} &bull; created ${esc(day(a.created_at))} &bull; last sign-in ${a.last_login_at ? esc(stamp(a.last_login_at)) : 'never'}</p>
      <div class="chips">${statusPills(a)}</div>
      <form data-main>
        <p class="form-error" role="alert" hidden></p>
        <div class="field-row">
          <div class="field"><label for="mFirst">First name</label><input id="mFirst" name="first_name" maxlength="60" required value="${esc(a.first_name)}"></div>
          <div class="field"><label for="mMiddle">Middle name (optional)</label><input id="mMiddle" name="middle_name" maxlength="60" value="${esc(a.middle_name)}"></div>
        </div>
        <div class="field-row">
          <div class="field"><label for="mLast">Last name</label><input id="mLast" name="last_name" maxlength="60" required value="${esc(a.last_name)}"></div>
          <div class="field"><label for="mSuffix">Suffix (optional)</label><select id="mSuffix" name="suffix">${suffixOptions(a.suffix)}</select></div>
        </div>
        ${a.level === 'operator' ? '' : `<div class="field"><label for="mAff">Affiliation</label><select id="mAff" name="affiliation_id">${affOptions(a.level, a.affiliation_id)}</select></div>`}
        ${a.level === 'donor' ? contactField('mContact', a.contact || '') : ''}
        <div class="field"><label for="mEmail">Email</label><input id="mEmail" name="email" type="email" maxlength="190" required value="${esc(a.email)}"></div>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Close</button><button type="submit" class="pill solid">Save changes</button></div>
      </form>
      <div class="zone">
        <h3>Account actions</h3>
        ${me ? '<p class="hint">This is your own account. To change your password use <a href="../change-password.php">Change password</a>.</p>' : ''}
        <div class="zone-btns">
          <button type="button" class="pill" id="aReset" ${me ? 'disabled' : ''}>Reset password</button>
          ${a.locked ? '<button type="button" class="pill" id="aUnlock">Unlock</button>' : ''}
          ${a.active
            ? `<button type="button" class="pill danger-outline" id="aDeactivate" ${me ? 'disabled' : ''}>Deactivate</button>`
            : '<button type="button" class="pill" id="aReactivate">Reactivate</button>'}
        </div>
      </div>`,
    async (fd) => {
      await act({
        action: 'update_account', account_id: a.id,
        first_name: fd.get('first_name'), middle_name: fd.get('middle_name'), last_name: fd.get('last_name'),
        suffix: fd.get('suffix'), affiliation_id: fd.get('affiliation_id') || 0, email: fd.get('email'),
        contact_number: fd.get('contact_number') || '',
      });
      closeDialog();
    });

    if (a.level === 'donor') {
      const sync = () => { $('#mContactWrap').hidden = !isIndividual($('#mAff').value); };
      $('#mAff').addEventListener('change', sync);
      sync();
    }

    const on = (id, fn) => { const el = $(id); if (el) el.addEventListener('click', fn); };
    on('#aReset', () => confirmDialog(`Reset password for ${a.name}?`,
      'A temporary password is created and shown once. They are signed out everywhere and must choose a new password at their next sign-in.', 'Reset password',
      async () => { const res = await act({ action: 'reset_password', account_id: a.id }); passwordDialog('Temporary password', 'Pass this to the person in a safe way. They choose a new password at their next sign-in.', res); }, false));
    on('#aUnlock', async () => { try { await act({ action: 'unlock', account_id: a.id }); closeDialog(); } catch (e) { toast(e.message); } });
    on('#aDeactivate', () => confirmDialog(`Deactivate ${a.name}?`, 'They are signed out right away and cannot log in until you reactivate the account. Their records stay.', 'Deactivate',
      async () => { await act({ action: 'set_active', account_id: a.id, active: false }); closeDialog(); }));
    on('#aReactivate', async () => { try { await act({ action: 'set_active', account_id: a.id, active: true }); closeDialog(); } catch (e) { toast(e.message); } });
  }

  /* ---------- Add account ---------- */
  function addDialog() {
    openDialog(`
      <h2 id="umDialogTitle">Add account</h2>
      <p class="hint">A temporary password is created and shown once. The person must choose their own at first sign-in.</p>
      <form data-main>
        <p class="form-error" role="alert" hidden></p>
        <div class="field"><label for="nRole">Role</label>
          <select id="nRole" name="level">
            <option value="operator">Operator</option><option value="adviser">Adviser</option>
            <option value="donor">Donor</option><option value="admin">Admin</option>
          </select></div>
        <div class="field-row">
          <div class="field"><label for="nFirst">First name</label><input id="nFirst" name="first_name" maxlength="60" required></div>
          <div class="field"><label for="nMiddle">Middle name (optional)</label><input id="nMiddle" name="middle_name" maxlength="60"></div>
        </div>
        <div class="field-row">
          <div class="field"><label for="nLast">Last name</label><input id="nLast" name="last_name" maxlength="60" required></div>
          <div class="field"><label for="nSuffix">Suffix (optional)</label><select id="nSuffix" name="suffix">${suffixOptions('')}</select></div>
        </div>
        <div class="field" id="nAffWrap"><label for="nAff">Affiliation</label><select id="nAff" name="affiliation_id"></select></div>
        <div class="field-row" id="nNewWrap" hidden>
          <div class="field"><label for="nNewName">Name</label><input id="nNewName" name="new_affiliation" maxlength="60"></div>
          <div class="field"><label for="nNewType">Type</label><select id="nNewType" name="new_category">
            <option value="school">School</option><option value="restaurant">Restaurant</option><option value="stall">Stall</option>
          </select></div>
        </div>
        ${contactField('nContact', '')}
        <div class="field"><label for="nEmail">Email</label><input id="nEmail" name="email" type="email" maxlength="190" required></div>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Create account</button></div>
      </form>`,
    async (fd) => {
      const res = await act({
        action: 'create_account', level: fd.get('level'), first_name: fd.get('first_name'), middle_name: fd.get('middle_name'),
        last_name: fd.get('last_name'), suffix: fd.get('suffix'), affiliation_id: fd.get('affiliation_id') || 0, email: fd.get('email'),
        contact_number: fd.get('contact_number') || '', new_affiliation: fd.get('new_affiliation') || '', new_category: fd.get('new_category') || '',
      });
      passwordDialog('Account created', `Give the person this temporary password. At their first sign-in they enter a code sent to their email, then choose a new password. ${res.mail_note}`, res);
    });

    const syncFields = () => {
      const level = $('#nRole').value;
      const aff = $('#nAff').value;
      $('#nNewWrap').hidden = !(level === 'donor' && aff === 'new');
      $('#nContactWrap').hidden = !(level === 'donor' && isIndividual(aff));
    };
    const syncAff = () => {
      const level = $('#nRole').value;
      $('#nAffWrap').hidden = level === 'operator';     // operators have one automatic affiliation
      $('#nAff').innerHTML = affOptions(level) + (level === 'donor' ? '<option value="new">+ Add a new school, restaurant or stall…</option>' : '');
      syncFields();
    };
    $('#nRole').addEventListener('change', syncAff);
    $('#nAff').addEventListener('change', syncFields);
    syncAff();
  }

  /* ---------- Events ---------- */
  $('#addAccount').addEventListener('click', () => { if (S.data) addDialog(); });

  $('#reqList').addEventListener('click', async (e) => {
    const ap = e.target.closest('[data-approve]');
    const rj = e.target.closest('[data-reject]');
    if (ap) {
      ap.disabled = true;
      try { await act({ action: 'approve_request', request_id: Number(ap.dataset.approve) }); }
      catch (ex) { toast(ex.message); ap.disabled = false; }
    } else if (rj) {
      const r = S.data.requests.pending.find((x) => x.id === Number(rj.dataset.reject));
      confirmDialog(`Reject ${r.full_name}?`, 'No account is created. They can submit a new request later.', 'Reject request',
        async () => { await act({ action: 'reject_request', request_id: r.id }); closeDialog(); });
    }
  });

  $('#resetList').addEventListener('click', (e) => {
    const rs = e.target.closest('[data-reset]');
    const ds = e.target.closest('[data-dismiss]');
    if (rs) {
      const r = S.data.resets.pending.find((x) => x.account_id === Number(rs.dataset.reset));
      confirmDialog(`Reset password for ${r.name}?`, 'A temporary password is created and shown once. They are signed out everywhere and must choose a new password at their next sign-in.', 'Reset password',
        async () => { const res = await act({ action: 'reset_password', account_id: r.account_id }); passwordDialog('Temporary password', 'Pass this to the person in a safe way. They choose a new password at their next sign-in.', res); }, false);
    } else if (ds) {
      confirmDialog('Dismiss this request?', 'Nothing changes for the account. Use this when the person remembered their password.', 'Dismiss',
        async () => { await act({ action: 'dismiss_reset', request_id: Number(ds.dataset.dismiss) }); closeDialog(); }, false);
    }
  });

  $('#acctRows').addEventListener('click', (e) => {
    const b = e.target.closest('[data-manage]');
    if (b) manageDialog(S.data.accounts.rows.find((x) => x.id === Number(b.dataset.manage)));
  });

  let searchTimer;
  $('#acctSearch').addEventListener('input', (e) => { S.q = e.target.value.trim(); clearTimeout(searchTimer); searchTimer = setTimeout(() => { S.json = ''; load(); }, 250); });
  $('#acctRole').addEventListener('change', (e) => { S.role = e.target.value; S.json = ''; load(); });
  $('#acctStatus').addEventListener('change', (e) => { S.status = e.target.value; S.json = ''; load(); });

  /* Live refresh: pauses while the tab is hidden */
  load();
  setInterval(() => { if (!document.hidden) load(true); }, REFRESH_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(true); });
})();
