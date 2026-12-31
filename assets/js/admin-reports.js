(() => {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const API = '../api/admin/reports.php';
  const CSRF = $('meta[name="csrf-token"]').content;
  const esc = (v) => String(v ?? '').replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
  const date = (v, time) => (v ? new Date(v.replace(' ', 'T')).toLocaleString('en-US', { month: 'short', day: 'numeric', year: 'numeric', ...(time && { hour: 'numeric', minute: '2-digit' }) }) : '—');
  const FMT = { pdf: 'PDF', xlsx: 'Excel', csv: 'CSV' };
  const pill = (s) => `<span class="pill ${s}">${s}</span>`;
  const gen = $('#gen'), filters = $('#filters');
  let data, type = 'batches', page = 1, sel = 0, seq = 0, busy = false, panelKey = '';

  /* Only touch the DOM when the content changed, so polling never breaks hover, focus or open menus. */
  const put = (id, html) => { const el = $(id); if (el._html !== html) { el._html = html; el.innerHTML = html; } };
  const options = (el, list) => {
    const keep = el.value, first = el.options[0].outerHTML;
    put('#' + el.id, first + list.map((o) => `<option value="${esc(o.id)}">${esc(o.label)}</option>`).join(''));
    el.value = [...el.options].some((o) => o.value === keep) ? keep : el.options[0].value;
  };

  async function request(url, opts = {}) {
    const res = await fetch(url, opts);
    const body = await res.json().catch(() => ({}));
    if (res.status === 401) location.href = '../login.php?role=admin';
    if (!res.ok) throw new Error(body.error || 'The server did not respond.');
    return body;
  }
  const post = (payload) => request(API, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF }, body: JSON.stringify(payload) });

  async function load(live) {
    const mine = ++seq, f = filters.elements;
    const q = new URLSearchParams({ q: f.q.value, days: f.fdays.value, type: f.type.value, by: f.by.value, status: f.status.value, page, sel });
    try {
      const d = await request(`${API}?${q}`, live ? { headers: { 'X-Live': '1' } } : {});
      if (mine !== seq) return;   // an older answer arrived late
      data = d; page = d.page; $('#banner').hidden = true; render();
    } catch (e) { $('#banner').textContent = e.message; $('#banner').hidden = false; }
  }

  function renderForm() {
    put('#types', data.types.map((t) => `<button type="button" role="radio" class="type${t.available ? '' : ' off'}" data-type="${t.key}" aria-checked="${t.key === type}"><b>${esc(t.name)}</b><small>${esc(t.summary)}</small></button>`).join(''));
    const t = data.types.find((x) => x.key === type), scope = gen.elements.scope;
    scope.previousElementSibling.textContent = t.scope === 'bin' ? 'Bin' : 'Batch';
    options(scope, data.scopes[t.scope] || []);
    scope.disabled = t.scope === 'none';
    const charts = gen.querySelector('[value="charts"]');
    charts.disabled = gen.elements.format.value !== 'pdf';
    charts.parentElement.title = charts.disabled ? 'Charts are only in PDF files' : '';
    $('#go').disabled = busy || !t.available;
    $('#go').title = t.available ? '' : 'No accounting data in BioLoop yet';
  }

  function render() {
    renderForm();
    const s = data.stats;
    $('#pendingTitle').textContent = `Export requests (${data.pending.length})`;
    put('#pending', data.pending.slice(0, 2).map((r) => `<li><div><b>${esc(r.type)} - ${esc(r.scope)}</b><small>${esc(r.requester)} • ${FMT[r.format]}</small></div><button type="button" class="btn solid" style="min-width:0" data-review="${r.id}">Review</button></li>`).join('') || '<li>No requests waiting.</li>');
    put('#recent', data.recent.map((r) => `<li><div><b>${esc(r.type)} - ${esc(r.scope)}</b><small>${date(r.at)} • ${FMT[r.format]}</small></div>${r.live ? `<a class="dl" href="${API}?download=${r.id}" title="Download" aria-label="Download">⤓</a>` : '<span class="dl" title="Expired">⤓</span>'}</li>`).join('') || '<li>Nothing generated yet.</li>');
    put('#stats', [['Pending', s.pending, s.oldest ? `Oldest: ${date(s.oldest)}` : 'None waiting'], ['Approved (30 days)', s.approved, `${s.expired} expired`], ['Rejected', s.rejected, s.last_rejected ? `Last: ${date(s.last_rejected)}` : 'None'], ['Total downloadable', s.live, 'active and unexpired']]
      .map(([a, b, c]) => `<div><span class="label">${a}</span><b>${b}</b><small>${c}</small></div>`).join(''));
    options(filters.elements.type, data.types.map((t) => ({ id: t.key, label: t.name })));
    options(filters.elements.by, data.requesters);
    const current = data.selected;
    put('#rows', data.list.map((r) => `<tr data-id="${r.id}" tabindex="0" aria-selected="${current?.id === r.id}"><td><b>${r.code}</b><td>${esc(r.requester)}<td>${esc(r.type)}<td>${esc(r.scope)}<td>${FMT[r.format]}<td>${date(r.at)}<td>${pill(r.status)}</tr>`).join('') || '<tr><td colspan="7">No requests match these filters.</td></tr>');
    const start = (page - 1) * data.size;
    $('#showing').textContent = data.total ? `Showing ${start + 1} - ${start + data.list.length} of ${data.total} export requests` : 'No export requests';
    $('#prev').hidden = page === 1;
    $('#next').disabled = start + data.size >= data.total;
    put('#logs', data.logs.map((l) => `<tr><td>${date(l.at, true)}<td>${l.action}<td>${esc(l.who)}<td>${esc(l.detail)}</tr>`).join('') || '<tr><td colspan="4">No activity yet.</td></tr>');
    renderPanel(current);
  }

  function renderPanel(r) {
    const key = r ? r.id + r.status : '';
    if (key === panelKey && r) return;   // keep what the admin is typing
    panelKey = key;
    const item = (a, b) => `<div><span class="label">${a}</span>${b}</div>`;
    $('#panel')._html = null;
    put('#panel', !r ? '<p>Select a request to review it.</p>' : `
      <div class="head"><h2>${r.code} <span class="pill">${FMT[r.format]}</span></h2>${pill(r.status)}</div>
      <div class="grid2">${item('Requested by', esc(r.requester))}${item('Date requested', date(r.at, true))}${item('Report type', `${esc(r.type)}<br><small>${esc(r.module)}</small>`)}${item('Scope', esc(r.scope))}</div>
      ${item('Reason given', esc(r.reason))}
      <div style="margin:18px 0"><span class="label">Content</span>${r.content.map((c) => `<div class="line">${esc(c.name)}<span class="pill${c.inc ? ' yes' : ''}">${c.inc ? 'Included' : 'Not included'}</span></div>`).join('')}</div>
      ${r.status === 'pending' ? `
        <label class="label" for="hours">Download link expires after</label><select id="hours"><option value="24">24 hours</option><option value="1">1 hour</option><option value="168">7 days</option></select>
        <label class="label" for="remarks">Remarks (required to reject)</label><textarea id="remarks" maxlength="255" placeholder="Reason for rejection"></textarea>
        <div class="acts"><button type="button" class="btn solid" data-decide="approved">Approve</button><button type="button" class="btn danger" data-decide="rejected">Reject</button></div>`
      : `${r.remarks ? item('Remarks', esc(r.remarks)) : ''}${r.expires ? item(r.status === 'expired' ? 'Link expired' : 'Link expires', date(r.expires, true)) : ''}
        ${r.status === 'approved' ? `<p style="margin-top:14px"><a class="btn" style="display:inline-grid;place-items:center;text-decoration:none;color:inherit" href="${API}?download=${r.run}">Download file</a></p>` : ''}`}`);
  }

  function route() {
    const tab = ['requests', 'log'].includes(location.hash.slice(1)) ? location.hash.slice(1) : 'dashboard';
    document.querySelectorAll('.view').forEach((v) => { v.hidden = v.id !== `v-${tab}`; });
    document.querySelectorAll('.band a').forEach((a) => a.toggleAttribute('aria-current', a.hash === `#${tab}`));
  }

  gen.addEventListener('click', (e) => { const b = e.target.closest('[data-type]'); if (b) { type = b.dataset.type; gen.elements.scope.value = '0'; renderForm(); } });
  gen.addEventListener('change', () => data && renderForm());
  gen.addEventListener('submit', async (e) => {
    e.preventDefault();
    const f = new FormData(gen);
    busy = true; $('#go').disabled = true; $('#go').textContent = 'Generating…';
    try {
      const r = await post({ action: 'generate', type, days: f.get('days'), scope: f.get('scope'), format: f.get('format'), purpose: f.get('purpose'), sections: f.getAll('sections') });
      window.BioLoop.toast(r.message);
      location.assign(`${API}?download=${r.run}`);
      setTimeout(load, 800);
    } catch (err) { window.BioLoop.toast(err.message); }
    busy = false; $('#go').textContent = 'Generate'; renderForm();
  });
  $('#pending').addEventListener('click', (e) => {
    const id = e.target.dataset.review;
    if (!id) return;
    sel = Number(id); filters.reset(); page = 1; location.hash = 'requests'; load();
  });
  $('#rows').addEventListener('click', (e) => { const tr = e.target.closest('[data-id]'); if (tr) { sel = Number(tr.dataset.id); load(); } });
  $('#rows').addEventListener('keydown', (e) => { if (e.key === 'Enter') e.target.click(); });
  $('#panel').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-decide]');
    if (!b) return;
    const payload = { action: 'decide', id: data.selected.id, decision: b.dataset.decide, hours: $('#hours').value, remarks: $('#remarks').value.trim() };
    if (payload.decision === 'rejected' && !payload.remarks) { $('#remarks').focus(); window.BioLoop.toast('Give a reason for rejecting.'); return; }
    b.disabled = true;
    try { window.BioLoop.toast((await post(payload)).message); sel = payload.id; } catch (err) { window.BioLoop.toast(err.message); b.disabled = false; }
    load();
  });
  let typing;
  filters.addEventListener('input', () => { clearTimeout(typing); typing = setTimeout(() => { page = 1; sel = 0; load(); }, 250); });
  $('#prev').addEventListener('click', () => { page -= 1; sel = 0; load(); });
  $('#next').addEventListener('click', () => { page += 1; sel = 0; load(); });
  window.addEventListener('hashchange', () => { route(); load(); });
  route(); load();
  setInterval(() => { if (!document.hidden && !busy) load(true); }, Number($('meta[name="refresh-ms"]').content) || 3000);
})();
