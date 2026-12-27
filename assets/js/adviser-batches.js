/* BioLoop adviser Batch History: filters, paging and the batch profile on the right.
 * Data comes from api/adviser/batch_history.php (see includes/batch_profile.php). */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const { esc, day, html: profileHtml } = window.BatchProfile;
  const meta = (name) => ($(`meta[name="${name}"]`) || {}).content || '';
  const int = (n) => Number(n || 0).toLocaleString('en-US');
  const dash = '&ndash;';

  /* Only touch the page when the markup really changed, so hover and focus survive a refresh. */
  const shown = new WeakMap();
  function paint(el, markup) {
    if (shown.get(el) === markup) return;
    el.innerHTML = markup;
    shown.set(el, markup);
  }

  let data = window.HISTORY_INITIAL || null;
  let want = window.HISTORY_WANT || '';   // from a testing record's batch link: open on its page, then behave normally
  let page = want ? 0 : 1;
  let selected = want || null;

  const tag = (s) => `<span class="tag ${esc(s.tone)}">${esc(s.label)}</span>`;
  const num = (v, unit) => (v === null || v === undefined ? dash : esc(`${v} ${unit}`));

  function renderRows(rows) {
    paint($('#recRows'), rows.length ? rows.map((r) => `
      <tr data-code="${esc(r.code)}" tabindex="0" aria-selected="${r.code === selected}">
        <td class="code">${esc(r.code)}</td>
        <td class="code">${r.source.length ? esc(r.source.join(', ')) : dash}</td>
        <td class="code">${esc(day(r.converted))}</td>
        <td class="code">${num(r.starting_kg, 'kg')}</td>
        <td class="code">${r.ffa === null ? dash : esc(r.ffa)}</td>
        <td class="code">${num(r.biodiesel_kg, 'kg')}</td>
        <td class="code">${num(r.conversion, '%')}</td>
        <td>${tag(r.status)}</td>
      </tr>`).join('') : '<tr class="empty-row"><td colspan="8">No batches match these filters.</td></tr>');
  }

  function renderPager(d) {
    const from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
    const to = Math.min(d.total, d.page * d.per_page);
    $('#showing').textContent = d.total ? `Showing ${int(from)} - ${int(to)} of ${int(d.total)} batch${d.total === 1 ? '' : 'es'}` : 'No batches';
    $('#prevBtn').disabled = d.page <= 1;
    $('#nextBtn').disabled = d.page >= d.pages;
  }

  function renderSources(list) {
    const sel = $('#fSource'), keep = sel.value;
    const markup = '<option value="">All</option>' + list.map((c) => `<option value="${esc(c)}">${esc(c)}</option>`).join('');
    if (shown.get(sel) !== markup) { sel.innerHTML = markup; shown.set(sel, markup); sel.value = keep; }
  }

  function renderDetail(p) {
    if (!p) { paint($('#detail'), '<p class="detail-empty">Select a batch to see its profile.</p>'); return; }
    paint($('#detail'), `
      <div class="d-head">
        <span class="d-code">${esc(p.code)}</span>${tag(p.status)}
        <a class="open-report" href="reports.php?batch=${encodeURIComponent(p.code)}" title="Open the full report" aria-label="Open the full report of ${esc(p.code)}"><svg class="ic"><use href="#i-external"/></svg></a>
      </div>
      <div class="profile">${profileHtml(p)}</div>`);
  }

  function render() {
    if (!data) return;
    page = data.page;
    if (want) { selected = want; want = ''; }   // only the first paint honours the link
    else if (!data.rows.some((r) => r.code === selected) && !(data.profile && data.profile.code === selected)) {
      selected = data.rows.length ? data.rows[0].code : null;
    }
    renderSources(data.sources);
    renderRows(data.rows);
    renderPager(data);
    renderDetail(data.profile && data.profile.code === selected ? data.profile : null);
  }

  /* ---------- Loading and live refresh ---------- */
  let seq = 0, timer;
  async function load(background = false) {
    clearTimeout(timer);
    const mine = ++seq;
    const qs = new URLSearchParams({ q: $('#fQ').value.trim(), days: $('#fDays').value, source: $('#fSource').value, stage: $('#fStage').value, page, batch: selected || '' });
    try {
      const res = await fetch(`../api/adviser/batch_history.php?${qs}`, { cache: 'no-store', headers: background ? { 'X-Live': '1' } : {} });
      if (res.status === 401) { location.href = '../login.php?role=adviser'; return; }
      const body = await res.json().catch(() => null);
      if (!res.ok || !body) throw new Error((body && body.error) || `The server answered with status ${res.status}.`);
      if (mine !== seq) return;
      $('#banner').hidden = true;
      data = body;
      render();
    } catch (err) {
      if (mine !== seq) return;
      $('#banner').textContent = err.message === 'Failed to fetch' ? 'Could not reach the server.' : err.message;
      $('#banner').hidden = false;
    }
    if (!document.hidden) timer = setTimeout(() => load(true), Number(meta('refresh-ms')) || 3000);
  }

  const refilter = () => { page = 1; load(); };
  let typing;
  $('#fQ').addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(refilter, 250); });
  ['#fDays', '#fSource', '#fStage'].forEach((id) => $(id).addEventListener('change', refilter));
  $('#prevBtn').addEventListener('click', () => { page = Math.max(1, page - 1); load(); });
  $('#nextBtn').addEventListener('click', () => { page += 1; load(); });

  function choose(tr) {
    if (!tr || !tr.dataset.code) return;
    selected = tr.dataset.code;
    renderRows(data.rows);
    load();   // brings that batch's profile
    if (matchMedia('(max-width: 1100px)').matches) $('#detail').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  $('#recRows').addEventListener('click', (e) => choose(e.target.closest('tr')));
  $('#recRows').addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(e.target.closest('tr')); }
  });

  document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else load(true); });

  render();
  load();
})();
