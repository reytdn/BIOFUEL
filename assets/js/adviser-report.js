/* BioLoop adviser Reports: the full report of one batch (profile, current test results, remarks).
 * Data comes from api/adviser/batch_report.php (see includes/batch_profile.php). Remarks post to api/adviser/remark.php. */
(() => {
  'use strict';
  if (!window.REPORT_BATCH) return;

  const $ = (sel, root = document) => root.querySelector(sel);
  const { esc, html: profileHtml } = window.BatchProfile;
  const meta = (name) => ($(`meta[name="${name}"]`) || {}).content || '';
  const pad = (n) => String(n).padStart(2, '0');
  const toDate = (sql) => new Date(String(sql).replace(' ', 'T'));
  const shortDay = (sql) => { const d = toDate(sql); return `${pad(d.getDate())} ${d.toLocaleDateString('en-US', { month: 'short' }).toUpperCase()} ${d.getFullYear()}`; };
  const stamp = (sql) => { const d = toDate(sql); return `${d.toLocaleDateString('en-US', { month: 'short' })} ${pad(d.getDate())}, ${pad(d.getHours())}:${pad(d.getMinutes())}`; };
  const initials = (name) => String(name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');
  const ROLES = { adviser: 'Adviser', operator: 'Operator', admin: 'Admin' };
  const withUnit = (v, u) => `${v}${u ? ' ' + u : ''}`;

  const shown = new WeakMap();
  function paint(el, markup) {
    if (shown.get(el) === markup) return;
    el.innerHTML = markup;
    shown.set(el, markup);
  }

  let batch = window.REPORT_BATCH;
  let data = window.REPORT_INITIAL || null;
  let filters = { categories: [], status: '', days: '0', remarks: '' };
  let target = null;   // test id the composer is writing on

  /* ---------- Rendering ---------- */
  function renderHead(p, counts) {
    $('#rpCode').textContent = p.code;
    paint($('#rpStatus'), `<span class="tag ${esc(p.status.tone)}">${esc(p.status.label)}</span>`);
    paint($('#rpProfile'), profileHtml(p));
    paint($('#rpChips'), (counts.failed ? `<span class="tag tag-fail">${counts.failed} failed</span>` : '') + `<span class="tag tag-ok">${counts.passed} passed</span>`);
  }

  function renderTests(tests, counts) {
    const groupOf = (t) => (t.blend ? `${t.category} · ${t.blend}` : t.category);
    let last = null, out = '';
    for (const t of tests) {
      const g = groupOf(t);
      if (g !== last) { out += `<tr class="grp"><td colspan="8">${esc(g)}</td></tr>`; last = g; }
      out += `<tr data-id="${t.id}">
        <td class="param">${esc(t.parameter)}</td>
        <td>${esc(t.method)}</td>
        <td class="code">${esc(t.standard)}</td>
        <td class="code">${esc(withUnit(t.result, t.unit))}</td>
        <td class="code">${esc(`${t.limit_type === 'min' ? '≥' : '≤'} ${withUnit(t.limit, t.limit_unit)}`)}</td>
        <td><span class="tag ${t.status === 'pass' ? 'tag-pass' : 'tag-fail'}">${t.status === 'pass' ? 'Pass' : 'Fail'}</span></td>
        <td class="code">${esc(shortDay(t.tested_at))}</td>
        <td>${t.remarks ? `<button type="button" class="remark-link" data-remark="${t.id}">${t.remarks}</button>` : `<button type="button" class="remark-link none" data-remark="${t.id}">0</button>`}</td>
      </tr>`;
    }
    const msg = counts.total ? 'No test results match this filter.' : 'No tests have been recorded on this batch yet.';
    paint($('#rpRows'), out || `<tr class="empty-row"><td colspan="8">${msg}</td></tr>`);
    $('#rpRows').dataset.count = tests.length;
  }

  function renderThread(list) {
    paint($('#rpThread'), list.length ? list.map((m) => `
      <li class="remark${m.mine ? ' mine' : ''}">
        <span class="avatar" aria-hidden="true">${esc(initials(m.author))}</span>
        <div class="r-body">
          <div class="r-meta"><b>${esc(m.mine ? 'You' : m.author)}</b><span class="role">${esc(ROLES[m.role] || m.role)}</span><time>${esc(stamp(m.at))}</time><span class="chip">${esc(m.test)}</span></div>
          <p>${esc(m.body)}</p>
        </div></li>`).join('') : '<li class="none">No remarks on this batch yet.</li>');
  }

  /* The test picker lists every current test, whatever the filter hides. It is rebuilt only when the list changes. */
  let allTests = [];
  function renderPicker() {
    const sel = $('#remarkTest');
    const markup = allTests.map((t) => `<option value="${t.id}">${esc((t.blend ? `${t.category} ${t.blend}` : t.category) + ' – ' + t.parameter)}</option>`).join('');
    if (shown.get(sel) !== markup) {
      sel.innerHTML = markup || '<option value="">No tests recorded</option>';
      shown.set(sel, markup);
    }
    if (!allTests.some((t) => t.id === target)) target = allTests.length ? allTests[0].id : null;
    sel.value = target ?? '';
    updateComposer();
  }

  function render() {
    if (!data) return;
    renderHead(data.profile, data.counts);
    renderTests(data.tests, data.counts);
    renderThread(data.remarks);
    renderPicker();
    const n = filters.categories.length + (filters.status ? 1 : 0) + (filters.days !== '0' ? 1 : 0) + (filters.remarks ? 1 : 0);
    $('#filterN').hidden = n === 0; $('#filterN').textContent = n;
  }

  /* ---------- Loading ---------- */
  let seq = 0, timer;
  async function load(background = false) {
    clearTimeout(timer);
    const mine = ++seq;
    const qs = new URLSearchParams({ batch, categories: filters.categories.join(','), status: filters.status, days: filters.days, remarks: filters.remarks });
    try {
      const res = await fetch(`../api/adviser/batch_report.php?${qs}`, { cache: 'no-store', headers: background ? { 'X-Live': '1' } : {} });
      if (res.status === 401) { location.href = '../login.php?role=adviser'; return; }
      const body = await res.json().catch(() => null);
      if (!res.ok || !body) throw new Error((body && body.error) || `The server answered with status ${res.status}.`);
      if (mine !== seq) return;
      $('#banner').hidden = true;
      data = body;
      // The picker needs the unfiltered list: with a filter on, ask once more without it.
      allTests = (filters.categories.length || filters.status || filters.days !== '0' || filters.remarks) ? await unfiltered() : data.tests;
      render();
    } catch (err) {
      if (mine !== seq) return;
      $('#banner').textContent = err.message === 'Failed to fetch' ? 'Could not reach the server.' : err.message;
      $('#banner').hidden = false;
    }
    if (!document.hidden) timer = setTimeout(() => load(true), Number(meta('refresh-ms')) || 3000);
  }
  async function unfiltered() {
    const res = await fetch(`../api/adviser/batch_report.php?${new URLSearchParams({ batch })}`, { cache: 'no-store', headers: { 'X-Live': '1' } });
    const body = await res.json().catch(() => null);
    return res.ok && body ? body.tests : allTests;
  }

  /* ---------- Batch picker ---------- */
  $('#batchPick').addEventListener('change', (e) => {
    location.href = `reports.php?batch=${encodeURIComponent(e.target.value)}`;
  });

  /* ---------- Filter pop-over ---------- */
  const pop = $('#filterPop'), btn = $('#filterBtn');
  function setPop(open) { pop.hidden = !open; btn.setAttribute('aria-expanded', String(open)); }
  btn.addEventListener('click', (e) => { e.stopPropagation(); setPop(pop.hidden); });
  document.addEventListener('click', (e) => { if (!pop.hidden && !e.target.closest('.filter-wrap')) setPop(false); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') setPop(false); });
  $('#fpApply').addEventListener('click', () => {
    filters = {
      categories: [...pop.querySelectorAll('input[name=cat]:checked')].map((c) => c.value),
      status: $('#fStatus').value, days: $('#fDays').value, remarks: $('#fRemarks').value,
    };
    setPop(false); load();
  });
  $('#fpClear').addEventListener('click', () => {
    pop.querySelectorAll('input[name=cat]').forEach((c) => { c.checked = false; });
    $('#fStatus').value = ''; $('#fDays').value = '0'; $('#fRemarks').value = '';
    filters = { categories: [], status: '', days: '0', remarks: '' };
    setPop(false); load();
  });

  /* ---------- Remark composer ---------- */
  const box = () => $('#remarkText');
  let posting = false;
  function updateComposer() {
    $('#remarkCount').textContent = `${box().value.length} / ${box().maxLength}`;
    $('#remarkPost').disabled = box().value.trim() === '' || target == null || posting;
  }
  box().addEventListener('input', updateComposer);
  box().addEventListener('keydown', (e) => { if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $('#composer').requestSubmit(); } });
  $('#remarkTest').addEventListener('change', (e) => { target = Number(e.target.value) || null; updateComposer(); });
  $('#remarkClear').addEventListener('click', () => { box().value = ''; $('#remarkErr').hidden = true; updateComposer(); box().focus(); });
  $('#rpRows').addEventListener('click', (e) => {   // a remark count: write on that test
    const b = e.target.closest('[data-remark]');
    if (!b) return;
    target = Number(b.dataset.remark);
    $('#remarkTest').value = String(target);
    updateComposer();
    box().focus();
  });
  $('#composer').addEventListener('submit', async (e) => {
    e.preventDefault();
    const body = box().value.trim();
    if (target == null || !body || posting) return;
    posting = true; updateComposer();
    const err = $('#remarkErr'); err.hidden = true;
    try {
      const res = await fetch('../api/adviser/remark.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta('csrf-token') },
        body: JSON.stringify({ test_id: target, body }),
      });
      if (res.status === 401) { location.href = '../login.php?role=adviser'; return; }
      const out = await res.json().catch(() => null);
      if (!res.ok || !out) throw new Error((out && out.error) || `The server answered with status ${res.status}.`);
      box().value = '';
      await load();
    } catch (ex) {
      err.textContent = ex.message === 'Failed to fetch' ? 'Could not reach the server.' : ex.message;
      err.hidden = false;
    } finally {
      posting = false; updateComposer();
    }
  });

  document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else load(true); });

  allTests = data ? data.tests : [];
  render();
  load();
})();
