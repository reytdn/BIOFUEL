/* BioLoop admin - Donor Reward System page.
   Reads everything from api/admin/rewards.php and refreshes every few seconds, so a verified deposit,
   a redemption or a change made by another admin shows up here without reloading. */
(() => {
  'use strict';

  const API = '../api/admin/';
  const REFRESH_MS = Number(document.querySelector('meta[name="refresh-ms"]')?.content) || 3000;

  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const n = (v, d = 0) => Number(v).toLocaleString('en-US', { maximumFractionDigits: d });
  const stamp = (s) => {
    const d = new Date(String(s).replace(' ', 'T'));
    return isNaN(d) ? '' : d.toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
  };

  const S = { range: 'month', data: null, json: '', search: '', busy: false };

  /* ---------- AJAX ---------- */
  async function api(path, { params = {}, body, background = false } = {}) {
    const url = new URL(API + path, window.location.href);
    for (const [k, v] of Object.entries(params)) url.searchParams.set(k, v);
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

  function setLive(ok, text) {
    const el = $('#live');
    el.textContent = text;
    el.className = 'live ' + (ok ? 'on' : 'off');
  }

  /* ---------- Loading ---------- */
  let seq = 0;
  async function load(background = false) {
    const my = ++seq;
    try {
      const data = await api('rewards.php', { params: { range: S.range }, background });
      if (my !== seq) return;   // a newer request is already running
      $('#errorBanner').hidden = true;
      setLive(true, 'Live');
      const json = JSON.stringify(data, (k, v) => (k === 'server_time' ? undefined : v));
      if (json !== S.json) { S.json = json; S.data = data; render(); }
    } catch (e) {
      if (my !== seq) return;
      setLive(false, 'Offline');
      if (!background || !S.data) { $('#errorBanner').textContent = e.message; $('#errorBanner').hidden = false; }
    }
  }

  /* ---------- Rendering ---------- */
  const tierClass = (name) => ['gold', 'silver', 'bronze'].includes(String(name).toLowerCase()) ? String(name).toLowerCase() : '';
  const periodWord = () => ({ week: 'this week', month: 'this month', all: 'all time' }[S.range]);

  function render() {
    const d = S.data;
    const st = d.stats;

    $('#stActive').textContent = n(st.active);
    $('#stActiveNote').textContent = `of ${n(st.registered)} registered, ${periodWord()}`;
    $('#stIssued').textContent = n(st.points_issued);
    $('#stIssuedNote').textContent = `${n(st.liters, 1)} L verified, ${periodWord()}`;
    $('#stRedeemed').textContent = n(st.redeemed);
    $('#stRedeemedNote').textContent = `${n(st.points_spent)} pts spent, ${periodWord()}`;

    renderDonors();

    const pc = $('#pendingCount');
    pc.hidden = !st.pending;
    pc.textContent = `${st.pending} waiting`;
    $('#claimList').innerHTML = d.claims.map((c) => `
      <li class="claim">
        <span class="claim-main"><b>${esc(c.reward)}</b><small>${esc(c.donor)} (${esc(c.person)}) &bull; ${esc(c.code)} &bull; ${esc(stamp(c.created_at))}</small></span>
        <span class="claim-cost">${n(c.cost)} pts</span>
        <span class="status ${esc(c.status)}">${c.status === 'pending' ? 'Waiting' : c.status === 'claimed' ? 'Claimed' : 'Cancelled'}</span>
        ${c.status === 'pending' ? `<span class="claim-actions"><button class="mini" type="button" data-claim="${c.id}" data-status="claimed">Mark claimed</button><button class="mini danger" type="button" data-claim="${c.id}" data-status="cancelled">Cancel</button></span>` : ''}
      </li>`).join('') || '<li class="empty">No redemptions yet.</li>';

    $('#ruleBig').textContent = `${n(d.rule.points_per_liter)} points per liter`;
    $('#tierList').innerHTML = d.rule.tiers.map((t) => `<li><span>${esc(t.name)}</span><span>${n(t.min)}+ pts</span></li>`).join('');

    $('#catalog').innerHTML = d.rewards.map((r) => `
      <li class="${r.active ? '' : 'off'}">
        <span class="cat-icon"><svg class="ic"><use href="#i-trophy"/></svg></span>
        <span><b class="cat-name">${esc(r.name)}</b><span class="cat-meta">${n(r.cost)} pts &bull; ${r.stock === null ? 'unlimited' : n(r.stock) + ' left'} &bull; ${n(r.redeemed)} redeemed</span></span>
        <span class="cat-actions">
          <button class="switch ${r.active ? '' : 'off'}" type="button" data-toggle="${r.id}" aria-pressed="${r.active}">${r.active ? 'Enabled' : 'Disabled'}</button>
          <button class="mini" type="button" data-edit="${r.id}">Edit</button>
        </span>
      </li>`).join('') || '<li class="empty">No rewards yet. Add one.</li>';
  }

  function renderDonors() {
    const q = S.search.trim().toLowerCase();
    const rows = S.data.donors.filter((x) => !q || `${x.name} ${x.person} ${x.code} ${x.email}`.toLowerCase().includes(q));
    $('#donorRows').innerHTML = rows.map((x) => `
      <tr>
        <td><span class="rank">${x.rank}</span></td>
        <td class="donor"><b>${esc(x.name)}</b><small>${esc(x.person)} &bull; ${esc(x.code)}</small></td>
        <td class="num">${n(x.liters, 1)} L</td>
        <td class="num">${n(x.points)} pts</td>
        <td class="num">${n(x.balance)} pts</td>
        <td><span class="tier ${tierClass(x.tier)}">${esc(x.tier)}</span></td>
        <td><button class="mini" type="button" data-adjust="${x.id}">Adjust</button></td>
      </tr>`).join('') || `<tr><td colspan="7" class="empty">${q ? 'No donor matches your search.' : 'No donors yet.'}</td></tr>`;
  }

  /* ---------- Dialog ---------- */
  let lastFocus = null;
  function openDialog(html, onSubmit) {
    lastFocus = document.activeElement;
    const dlg = $('#rwDialog');
    dlg.innerHTML = html;
    $('#rwModal').hidden = false;
    const form = $('form', dlg);
    const err = $('.form-error', dlg);
    const first = $('input, select, button', dlg);
    if (first) first.focus();
    dlg.querySelectorAll('[data-close]').forEach((b) => b.addEventListener('click', closeDialog));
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
    $('#rwModal').hidden = true;
    $('#rwDialog').innerHTML = '';
    if (lastFocus && lastFocus.focus) lastFocus.focus();
  }
  $('#rwModal').addEventListener('mousedown', (e) => { if (e.target.id === 'rwModal') closeDialog(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('#rwModal').hidden) closeDialog(); });

  async function act(body, done) {
    const res = await api('reward_action.php', { body });
    toast(res.message);
    if (done) done();
    await load();
    return res;
  }

  /* ---------- Reward form (add / edit) ---------- */
  function rewardDialog(r) {
    const editing = !!r;
    openDialog(`
      <h2 id="rwDialogTitle">${editing ? 'Edit reward' : 'Add reward'}</h2>
      <p class="hint">Donors see changes within a few seconds.</p>
      <form>
        <p class="form-error" role="alert" hidden></p>
        <div class="field"><label for="fName">Name</label><input id="fName" name="name" maxlength="80" required value="${esc(r?.name)}"></div>
        <div class="field"><label for="fDesc">Description (optional)</label><input id="fDesc" name="description" maxlength="160" value="${esc(r?.description)}"></div>
        <div class="field-row">
          <div class="field"><label for="fCost">Cost (points)</label><input id="fCost" name="cost" type="number" min="1" max="100000" step="1" required value="${r ? r.cost : ''}"></div>
          <div class="field"><label for="fStock">Stock</label><input id="fStock" name="stock" type="number" min="0" max="100000" step="1" placeholder="Unlimited" value="${r && r.stock !== null ? r.stock : ''}"><small>Leave empty for unlimited.</small></div>
        </div>
        <label class="check"><input type="checkbox" name="active" ${!r || r.active ? 'checked' : ''}> Enabled (donors can redeem it)</label>
        <div class="dlg-actions">
          ${editing && r.redeemed === 0 ? '<button type="button" class="pill danger left" id="delReward">Delete</button>' : ''}
          <button type="button" class="pill" data-close>Cancel</button>
          <button type="submit" class="pill solid">${editing ? 'Save' : 'Add reward'}</button>
        </div>
      </form>`, (fd) => act({
      action: 'reward_save', id: r?.id || 0, name: fd.get('name'), description: fd.get('description'),
      cost: fd.get('cost'), stock: fd.get('stock'), active: fd.get('active') === 'on',
    }, closeDialog));

    const del = $('#delReward');
    if (del) del.addEventListener('click', () => confirmDialog(`Delete ${r.name}?`, 'It disappears from the catalog. This cannot be undone.', 'Delete', () => act({ action: 'reward_delete', id: r.id })));
  }

  function confirmDialog(title, text, label, run, danger = true) {
    openDialog(`
      <h2 id="rwDialogTitle">${esc(title)}</h2>
      <p class="hint">${esc(text)}</p>
      <form>
        <p class="form-error" role="alert" hidden></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Back</button><button type="submit" class="pill ${danger ? 'danger' : 'solid'}">${esc(label)}</button></div>
      </form>`, async () => { await run(); closeDialog(); });
  }

  /* ---------- Points rule ---------- */
  function ruleDialog() {
    const rule = S.data.rule;
    openDialog(`
      <h2 id="rwDialogTitle">Edit points rule</h2>
      <p class="hint">The new rate applies to deposits verified from now on. Tiers use the points a donor has earned in total.</p>
      <form>
        <p class="form-error" role="alert" hidden></p>
        <div class="field"><label for="fRate">Points per liter</label><input id="fRate" name="rate" type="number" min="1" max="1000" step="1" required value="${rule.points_per_liter}"></div>
        ${rule.tiers.map((t, i) => `<div class="field"><label for="fTier${t.id}">${esc(t.name)} starts at (points)</label><input id="fTier${t.id}" name="tier_${t.id}" type="number" min="0" step="1" required value="${t.min}" ${i === 0 ? 'readonly' : ''}></div>`).join('')}
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Save rule</button></div>
      </form>`, (fd) => act({
      action: 'rule_save', points_per_liter: fd.get('rate'),
      tiers: rule.tiers.map((t) => ({ id: t.id, min: fd.get(`tier_${t.id}`) })),
    }, closeDialog));
  }

  /* ---------- Manual points ---------- */
  function adjustDialog(donor) {
    openDialog(`
      <h2 id="rwDialogTitle">Adjust points</h2>
      <p class="hint">${esc(donor.name)} (${esc(donor.person)}) &bull; balance ${n(donor.balance)} pts. The donor is notified.</p>
      <form>
        <p class="form-error" role="alert" hidden></p>
        <div class="field"><label for="fDelta">Points to add (use a minus sign to remove)</label><input id="fDelta" name="delta" type="number" step="1" min="-10000" max="10000" required placeholder="e.g. 50 or -20"></div>
        <div class="field"><label for="fReason">Reason</label><input id="fReason" name="reason" maxlength="90" required placeholder="e.g. Bonus for referral"></div>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Apply</button></div>
      </form>`, (fd) => act({ action: 'points_adjust', donor_id: donor.id, delta: fd.get('delta'), reason: fd.get('reason') }, closeDialog));
  }

  /* ---------- Events ---------- */
  $('#rangeSeg').addEventListener('click', (e) => {
    const b = e.target.closest('[data-range]');
    if (!b || b.dataset.range === S.range) return;
    S.range = b.dataset.range;
    document.querySelectorAll('#rangeSeg button').forEach((x) => x.classList.toggle('on', x === b));
    S.json = '';
    load();
  });
  $('#donorSearch').addEventListener('input', (e) => { S.search = e.target.value; if (S.data) renderDonors(); });
  $('#addReward').addEventListener('click', () => rewardDialog(null));
  $('#editRule').addEventListener('click', () => { if (S.data) ruleDialog(); });

  $('#catalog').addEventListener('click', async (e) => {
    const t = e.target.closest('[data-toggle]');
    const ed = e.target.closest('[data-edit]');
    if (t) {
      const r = S.data.rewards.find((x) => x.id === Number(t.dataset.toggle));
      t.disabled = true;
      try { await act({ action: 'reward_toggle', id: r.id, active: !r.active }); }
      catch (ex) { toast(ex.message); t.disabled = false; }
    } else if (ed) {
      rewardDialog(S.data.rewards.find((x) => x.id === Number(ed.dataset.edit)));
    }
  });

  $('#claimList').addEventListener('click', (e) => {
    const b = e.target.closest('[data-claim]');
    if (!b) return;
    const c = S.data.claims.find((x) => x.id === Number(b.dataset.claim));
    if (b.dataset.status === 'claimed') {
      confirmDialog('Mark as claimed?', `${c.reward} for ${c.donor} (${c.code}) has been handed over.`, 'Mark claimed',
        () => act({ action: 'claim_update', id: c.id, status: 'claimed' }), false);
    } else {
      confirmDialog('Cancel this redemption?', `${n(c.cost)} points go back to ${c.donor} and the donor is notified.`, 'Cancel redemption',
        () => act({ action: 'claim_update', id: c.id, status: 'cancelled' }));
    }
  });

  $('#donorRows').addEventListener('click', (e) => {
    const b = e.target.closest('[data-adjust]');
    if (b) adjustDialog(S.data.donors.find((x) => x.id === Number(b.dataset.adjust)));
  });

  /* Export menu */
  const menu = $('#exportMenu');
  const setMenu = (open) => { menu.hidden = !open; $('#exportBtn').setAttribute('aria-expanded', String(open)); };
  $('#exportBtn').addEventListener('click', (e) => { e.stopPropagation(); setMenu(menu.hidden); });
  document.addEventListener('click', (e) => { if (!e.target.closest('#exportWrap')) setMenu(false); });
  $('#exportDonors').addEventListener('click', (e) => { e.currentTarget.href = `${API}rewards_export.php?type=donors&range=${S.range}`; setMenu(false); });
  $('#exportClaims').addEventListener('click', (e) => { e.currentTarget.href = `${API}rewards_export.php?type=claims`; setMenu(false); });

  /* Live refresh: pauses while the tab is hidden */
  load();
  setInterval(() => { if (!document.hidden) load(true); }, REFRESH_MS);
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(true); });
})();
