/* BioLoop adviser testing records: filters, paging and the record detail panel.
 * Data comes from api/adviser/testing_records.php (see includes/testing.php). Shared header behaviour is in admin-shell.js. */
(() => {
  'use strict';

  // The admin page reuses this script and points it at its own endpoints.
  const CFG = window.TESTING_CONFIG || { list: '../api/adviser/testing_records.php', remark: '../api/adviser/remark.php', login: '../login.php?role=adviser' };
  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const meta = (name) => ($(`meta[name="${name}"]`) || {}).content || '';
  const int = (n) => Number(n || 0).toLocaleString('en-US');
  const pad = (n) => String(n).padStart(2, '0');
  const toDate = (sql) => new Date(String(sql).replace(' ', 'T'));
  const shortDate = (sql) => { const d = toDate(sql); return `${pad(d.getMonth() + 1)}/${pad(d.getDate())}`; };
  const longStamp = (sql) => {
    const d = toDate(sql);
    return `${pad(d.getDate())} ${d.toLocaleDateString('en-US', { month: 'short' }).toUpperCase()} ${d.getFullYear()} • ${pad(d.getHours())}:${pad(d.getMinutes())}`;
  };

  /* Only touch the page when the markup really changed, so hover and focus survive a refresh. */
  const shown = new WeakMap();
  function paint(el, markup) {
    if (shown.get(el) === markup) return;
    el.innerHTML = markup;
    shown.set(el, markup);
  }

  let data = window.TESTING_INITIAL || null;
  let page = 1;
  let selected = null;   // id of the record shown on the right

  const withUnit = (v, u) => `${v}${u ? ' ' + u : ''}`;
  const tag = (status) => (status === 'pass' ? '<span class="tag tag-pass">Pass</span>' : '<span class="tag tag-fail">Fail</span>');
  const item = (r) => (r.blend ? `${r.category} ${r.blend}` : r.category);
  const limitText = (r) => `${r.limit_type === 'min' ? '≥' : '≤'} ${withUnit(r.limit, r.limit_unit)}`;

  /* ---------- Table ---------- */
  function renderRows(rows) {
    paint($('#recRows'), rows.length ? rows.map((r) => `
      <tr data-id="${r.id}" tabindex="0" aria-selected="${r.id === selected}">
        <td class="code">${esc(r.code)}</td>
        <td class="code">${esc(r.batch)}</td>
        <td>${esc(item(r))}</td>
        <td class="param">${esc(r.parameter)}</td>
        <td class="code">${esc(withUnit(r.result, r.unit))}</td>
        <td>${tag(r.status)}</td>
        <td class="when">${esc(shortDate(r.tested_at))}</td>
        <td>${r.remarks.length ? `<span class="has-remark">${r.remarks.length}</span>` : '<span class="no-remark">&ndash;</span>'}</td>
      </tr>`).join('') : '<tr class="empty-row"><td colspan="8">No testing records match these filters.</td></tr>');
  }

  function renderPager(d) {
    const from = d.total ? (d.page - 1) * d.per_page + 1 : 0;
    const to = Math.min(d.total, d.page * d.per_page);
    $('#showing').textContent = d.total ? `Showing ${int(from)} - ${int(to)} of ${int(d.total)} record${d.total === 1 ? '' : 's'}` : 'No records';
    $('#prevBtn').disabled = d.page <= 1;
    $('#nextBtn').disabled = d.page >= d.pages;
  }

  /* ---------- Detail panel ---------- */
  function renderDetail(r) {
    syncComposer(r);
    document.dispatchEvent(new CustomEvent('record:shown', { detail: r || null }));
    if (!r) { paint($('#detailBody'), '<p class="detail-empty">Select a record to see its details.</p>'); return; }
    paint($('#detailBody'), `
      <div class="d-head">
        <span class="d-code">${esc(r.code)}</span>${tag(r.status)}
        <span class="d-batch">BATCH ID: <a class="batch-link" href="batch-history.php?batch=${encodeURIComponent(r.batch)}" title="Open in Batch History">${esc(r.batch)}</a></span>
      </div>
      <dl class="d-grid">
        <div><dt>Parameter</dt><dd>${esc(r.parameter)}</dd></div>
        <div><dt>Result</dt><dd>${esc(withUnit(r.result, r.unit))}</dd></div>
        <div><dt>Standard</dt><dd>${esc(r.standard)}</dd></div>
        <div><dt>Limit</dt><dd>${esc(limitText(r))}</dd></div>
        <div><dt>Method</dt><dd>${esc(r.method)}</dd></div>
        <div><dt>Category</dt><dd>${esc(item(r))}</dd></div>
        <div><dt>Source bins</dt><dd>${r.source_bins.length ? esc(r.source_bins.join(', ')) : '&ndash;'}</dd></div>
        <div><dt>Tested by</dt><dd>${esc(r.tested_by || 'Unknown')}<small>${esc(longStamp(r.tested_at))}</small></dd></div>
        ${r.file ? `<div class="wide"><dt>Attached file</dt><dd>${esc(r.file)}</dd></div>` : ''}
      </dl>
      <section class="d-remarks"><h3>Remarks${r.remarks.length ? ` <span class="n">${r.remarks.length}</span>` : ''}</h3>${
        r.remarks.length ? `<ul class="thread">${r.remarks.map(remarkItem).join('')}</ul>` : '<p class="none">No remarks yet.</p>'}</section>`);
  }

  const initials = (name) => String(name || '?').split(/\s+/).filter(Boolean).slice(0, 2).map((w) => w[0].toUpperCase()).join('');
  const ROLES = { adviser: 'Adviser', operator: 'Operator', admin: 'Admin' };
  function remarkItem(m) {
    return `<li class="remark${m.mine ? ' mine' : ''}">
      <span class="avatar" aria-hidden="true">${esc(initials(m.author))}</span>
      <div class="r-body">
        <div class="r-meta"><b>${esc(m.mine ? 'You' : m.author)}</b><span class="role">${esc(ROLES[m.role] || m.role)}</span><time>${esc(longStamp(m.at))}</time></div>
        <p>${esc(m.body)}</p>
      </div></li>`;
  }

  /* ---------- Remark composer (lives outside the painted region so a draft survives the live refresh) ---------- */
  const drafts = new Map();   // record id -> unsent text
  let composerFor = null;
  const box = () => $('#remarkText');

  function syncComposer(r) {
    const form = $('#composer');
    form.hidden = !r;
    if (!r) { composerFor = null; return; }
    if (composerFor !== r.id) {   // another record was chosen: swap the draft
      composerFor = r.id;
      box().value = drafts.get(r.id) || '';
      $('#remarkErr').hidden = true;
      updateComposer();
    }
  }
  function updateComposer() {
    const len = box().value.length;
    $('#remarkCount').textContent = `${len} / ${box().maxLength}`;
    $('#remarkPost').disabled = box().value.trim() === '' || posting;
  }
  let posting = false;
  box().addEventListener('input', () => {
    if (composerFor != null) drafts.set(composerFor, box().value);
    updateComposer();
  });
  box().addEventListener('keydown', (e) => {
    if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); $('#composer').requestSubmit(); }
  });
  $('#composer').addEventListener('submit', async (e) => {
    e.preventDefault();
    const id = composerFor, body = box().value.trim();
    if (id == null || !body || posting) return;
    posting = true; updateComposer();
    const err = $('#remarkErr'); err.hidden = true;
    try {
      const res = await fetch(CFG.remark, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta('csrf-token') },
        body: JSON.stringify({ test_id: id, body }),
      });
      if (res.status === 401) { location.href = CFG.login; return; }
      const out = await res.json().catch(() => null);
      if (!res.ok || !out) throw new Error((out && out.error) || `The server answered with status ${res.status}.`);
      drafts.delete(id);
      if (composerFor === id) box().value = '';
      await load();   // pull the new remark in right away
    } catch (ex) {
      err.textContent = ex.message === 'Failed to fetch' ? 'Could not reach the server.' : ex.message;
      err.hidden = false;
    } finally {
      posting = false; updateComposer();
    }
  });

  function render() {
    if (!data) return;
    page = data.page;
    if (!data.records.some((r) => r.id === selected)) selected = data.records.length ? data.records[0].id : null;
    renderRows(data.records);
    renderPager(data);
    renderDetail(data.records.find((r) => r.id === selected));
  }

  /* ---------- Loading and live refresh ---------- */
  let seq = 0;
  let timer;

  async function load(background = false) {
    clearTimeout(timer);
    const mine = ++seq;
    const qs = new URLSearchParams({ q: $('#fQ').value.trim(), days: $('#fDays').value, category: $('#fCat').value, status: $('#fStatus').value, page });
    try {
      const res = await fetch(`${CFG.list}?${qs}`, {
        cache: 'no-store',
        headers: background ? { 'X-Live': '1' } : {},   // background refreshes do not count as activity for the idle logout
      });
      if (res.status === 401) { location.href = CFG.login; return; }
      const body = await res.json().catch(() => null);
      if (!res.ok || !body) throw new Error((body && body.error) || `The server answered with status ${res.status}.`);
      if (mine !== seq) return;   // a newer request is already on its way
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
  ['#fDays', '#fCat', '#fStatus'].forEach((id) => $(id).addEventListener('change', refilter));
  $('#prevBtn').addEventListener('click', () => { page = Math.max(1, page - 1); load(); });
  $('#nextBtn').addEventListener('click', () => { page += 1; load(); });

  function choose(tr) {
    if (!tr || !tr.dataset.id) return;
    selected = Number(tr.dataset.id);
    if (data) { renderRows(data.records); renderDetail(data.records.find((r) => r.id === selected)); }
    $(`#recRows tr[data-id="${selected}"]`)?.focus({ preventScroll: true });
    if (matchMedia('(max-width: 1100px)').matches) $('#detail').scrollIntoView({ behavior: 'smooth', block: 'nearest' });   // stacked layout: the panel is below
  }
  $('#recRows').addEventListener('click', (e) => choose(e.target.closest('tr')));
  $('#recRows').addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); choose(e.target.closest('tr')); }
  });

  document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else load(true); });

  render();
  load();
})();
