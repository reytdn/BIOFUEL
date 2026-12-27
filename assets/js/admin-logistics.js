/* BioLoop admin - Logistics Operations. Reads api/admin/logistics.php every few seconds, so an order an operator
   creates or moves along shows up here (and the other way round) without reloading. */
(() => {
  'use strict';
  const API = '../api/admin/';
  const REFRESH_MS = Number(document.querySelector('meta[name="refresh-ms"]')?.content) || 3000;
  const $ = (s, r = document) => r.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const n = (v, d = 1) => Number(v).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const day = (s) => new Date(`${String(s).slice(0, 10)}T00:00:00`).toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  const when = (s) => (s ? new Date(String(s).replace(' ', 'T')).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }) : '');
  const toast = (m) => window.BioLoop?.toast(m);
  const STATUS = { scheduled: 'Scheduled', in_transit: 'In transit', delivered: 'Delivered' };
  const PSTATUS = { scheduled: 'Scheduled', en_route: 'En route', collected: 'Collected', cancelled: 'Cancelled' };
  const S = { type: 'all', view: 'overview', only: 'all', pk: 'all', data: null, json: '', timer: null };

  async function api(path, body, background = false) {
    const headers = {};
    if (background) headers['X-Live'] = '1';
    if (body) { headers['Content-Type'] = 'application/json'; headers['X-CSRF-Token'] = $('meta[name="csrf-token"]')?.content || ''; }
    const res = await fetch(API + path, { method: body ? 'POST' : 'GET', headers, cache: 'no-store', body: body ? JSON.stringify(body) : undefined });
    if (res.status === 401) { location.href = '../login.php?role=admin'; throw new Error('Session expired.'); }
    const data = await res.json().catch(() => null);
    if (!res.ok || !data) throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
    return data;
  }

  const live = (ok, text) => { const el = $('#live'); el.className = `live ${ok ? 'on' : 'off'}`; el.textContent = text; };

  async function load(background = false) {
    clearTimeout(S.timer);
    try {
      const d = await api('logistics.php', null, background);
      $('#errorBanner').hidden = true; live(true, 'Live');
      const j = JSON.stringify(d);
      if (j !== S.json) { S.json = j; S.data = d; render(); }
    } catch (e) { live(false, 'Reconnecting…'); $('#errorBanner').textContent = e.message; $('#errorBanner').hidden = false; }
    if (!document.hidden) S.timer = setTimeout(() => load(true), REFRESH_MS);
  }
  document.addEventListener('visibilitychange', () => { if (!document.hidden) load(true); });

  async function act(body, done) {
    const r = await api('logistics_action.php', body);
    toast(r.message); done?.(); await load();
  }

  function showView() {
    const v = S.view;
    $('#overView').hidden = v !== 'overview'; $('#pickupView').hidden = v !== 'pickups'; $('#deliveryView').hidden = v !== 'deliveries';
    $('#newPickup').hidden = v === 'deliveries'; $('#newOrder').hidden = v === 'pickups';
    document.querySelectorAll('#viewSeg button').forEach((b) => b.classList.toggle('on', b.dataset.view === v));
    const slot = $(`[data-slot="${v}"]`); const map = $('#lgMap');
    if (map.parentElement !== slot) { slot.append(map); document.dispatchEvent(new CustomEvent('lg:view', { detail: v })); }
  }

  function renderOverview() {
    const d = S.data;
    const pk = d.pickups.filter((r) => ['scheduled', 'en_route'].includes(r.status));
    const out = d.orders.filter((o) => ['scheduled', 'in_transit'].includes(o.status));
    const done = d.orders.filter((o) => o.status === 'delivered');
    $('#ovStats').innerHTML = [
      ['Inbound', pk.length, `${d.pickup_stats.collected_month} picked up this month`],
      ['Outbound', out.length, `${d.stats.delivered_month} delivered this month`],
      ['Volume delivered', `${n(done.reduce((t, o) => t + o.liters, 0))} L`, 'in total to recipients'],
      ['Confirmed', done.length, `${d.stats.in_transit} unconfirmed in transit`],
    ].map(([t, v, s]) => `<div><span>${t}</span><b>${v}</b><small>${s}</small></div>`).join('');
    const rows = [
      ...(S.only !== 'outbound' ? pk.map((r) => [r.code, `${r.bin} to Lab`, when(r.planned), r.status, PSTATUS[r.status]]) : []),
      ...(S.only !== 'inbound' ? out.map((o) => [o.code, o.route, day(o.date), o.status, STATUS[o.status]]) : []),
    ];
    $('#taskRows').innerHTML = rows.map(([c, r, t, k, l]) => `<tr><td class="code">${esc(c)}</td><td>${esc(r)}</td><td>${t}</td><td><span class="status ${esc(k)}">${l}</span></td></tr>`).join('')
      || '<tr><td colspan="4" class="empty">No active tasks.</td></tr>';
  }
  document.addEventListener('lg:filter', (e) => { S.only = e.detail; if (S.data) renderOverview(); });

  function renderPickups() {
    const d = S.data; const ps = d.pickup_stats;
    $('#pkOpen').textContent = ps.open; $('#pkOpenNote').textContent = ps.next ? `${ps.next.split(' • ')[0]} • ${when(ps.next.split(' • ')[1])}` : 'Nothing scheduled';
    $('#pkDone').textContent = ps.collected_month; $('#pkLate').textContent = ps.late;
    const rows = d.pickups.filter((r) => S.pk === 'all' || (S.pk === 'open' ? ['scheduled', 'en_route'].includes(r.status) : S.pk === 'late' ? r.late : r.status === S.pk));
    const dash = '<span class="muted">—</span>';
    $('#pickupRows').innerHTML = rows.map((r) => {
      const open = ['scheduled', 'en_route'].includes(r.status);
      const act = open ? `${r.status === 'scheduled' ? `<button type="button" class="mini" data-pkact="enroute" data-code="${esc(r.code)}">En route</button>` : ''}<button type="button" class="mini" data-pkact="reschedule" data-code="${esc(r.code)}">Reschedule</button><button type="button" class="mini" data-pkact="cancel" data-code="${esc(r.code)}">Cancel</button>` : '';
      return `<tr><td><span class="code">${esc(r.code)}</span><small class="sub">${esc(r.bin)} • ${esc(r.site)}</small></td>
        <td>${when(r.planned)}<small class="sub">Requested ${when(r.requested)}</small></td>
        <td>${r.collected ? `${when(r.collected)}<small class="sub">${r.liters !== null ? `${n(r.liters)} L` : ''}</small>` : dash}</td>
        <td>${r.batch ? esc(r.batch) : (r.status === 'collected' ? '<span class="muted">Not in a batch yet</span>' : dash)}</td>
        <td><span class="pills"><span class="status ${esc(r.status)}">${PSTATUS[r.status]}</span>${r.late || r.collected_late ? '<span class="status late">Late</span>' : ''}</span></td>
        <td class="pk-actions">${act}</td></tr>`;
    }).join('')
      || '<tr><td colspan="6" class="empty">No pickups here yet.</td></tr>';
  }

  function render() {
    renderPickups(); renderOverview(); showView();
    const d = S.data; const st = d.stats;
    $('#stScheduled').textContent = st.scheduled;
    $('#stScheduledNote').textContent = st.next ? `${st.next} • ${day(st.next_date)}` : 'Nothing scheduled';
    $('#stTransit').textContent = st.in_transit;
    const t = d.orders.find((o) => o.status === 'in_transit');
    $('#stTransitNote').textContent = t ? t.code : 'Nothing on the road';
    $('#stDelivered').textContent = st.delivered_month;
    $('#stRelease').textContent = st.awaiting_release;

    const rows = d.orders.filter((o) => S.type === 'all' || o.status === S.type);
    $('#orderRows').innerHTML = rows.map((o) => `<tr data-code="${esc(o.code)}"><td class="code">${esc(o.code)}</td><td>${esc(o.route)}</td><td>${esc(o.ref)}</td><td>${day(o.date)}</td><td>${esc(o.created_by)}</td><td><span class="status ${esc(o.status)}">${STATUS[o.status]}</span></td></tr>`).join('')
      || '<tr><td colspan="6" class="empty">No delivery orders yet.</td></tr>';

    $('#releaseList').innerHTML = d.awaiting.map((b) => `<li><span><b>${esc(b.code)}</b><small>${n(b.liters)} L • ${esc(b.test)}${b.bins.length ? ` • ${esc(b.bins.join(', '))}` : ''}</small></span><button type="button" class="mini" data-release="${b.id}">Release</button></li>`).join('')
      || '<li class="lg-empty">No batch is waiting for release.</li>';
  }

  /* ---------- Windows ---------- */
  const modal = $('#rwModal'); const dialog = $('#rwDialog');
  const open = (html) => { dialog.innerHTML = html; modal.hidden = false; };
  const close = () => { modal.hidden = true; dialog.innerHTML = ''; };
  modal.addEventListener('mousedown', (e) => { if (e.target === modal) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.hidden) close(); });
  dialog.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) close(); });
  const opt = (v, t, s) => `<option value="${esc(v)}" ${s ? 'selected' : ''}>${esc(t)}</option>`;

  function newOrder() {
    const d = S.data;
    open(`<h2 id="rwDialogTitle">Create delivery order</h2><p class="hint">Delivers a released batch to a pilot recipient. Operators see it straight away.</p>
      <form novalidate>
        <div class="field"><label for="ref">Released batch</label><select id="ref" name="reference"></select></div>
        <div class="field"><label for="dest">Recipient</label><select id="dest" name="destination"></select></div>
        <div class="field"><label for="date">Date</label><input id="date" name="date" type="date" min="${esc(d.today)}" value="${esc(d.today)}" required></div>
        <p class="error" role="alert" hidden style="color:var(--red)"></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Create order</button></div>
      </form>`);
    const form = $('form', dialog);
    form.elements.reference.innerHTML = d.released.map((b) => opt(b.code, `${b.code} • ${n(b.liters)} L`)).join('') || opt('', 'No released batch yet');
    form.elements.destination.innerHTML = d.recipients.map((r) => opt(r, r)).join('');
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form)); const err = $('.error', form);
      try { await act({ action: 'order_new', ...v }, close); } catch (x) { err.textContent = x.message; err.hidden = false; }
    });
  }

  function newPickup() {
    const d = S.data; const dt = new Date(); dt.setHours(17, 0, 0, 0); if (dt <= new Date()) { dt.setDate(dt.getDate() + 1); dt.setHours(9, 0, 0, 0); }
    const local = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    open(`<h2 id="rwDialogTitle">Request pickup</h2><p class="hint">Operators see it straight away and log the collection.</p>
      <form novalidate>
        <div class="field"><label for="pkBin">Bin</label><select id="pkBin" name="bin_code">${d.bins.map((b) => `<option value="${esc(b.code)}" ${b.open ? 'disabled' : ''}>${esc(b.code)} • ${esc(b.location)}${b.open ? ' (open request)' : ''}</option>`).join('')}</select>${d.bins.every((b) => b.open) ? '<small class="hint">Every bin already has an open pickup request.</small>' : ''}</div>
        <div class="field"><label for="pkPri">Priority level</label><select id="pkPri" name="priority"><option value="standard">Standard</option><option value="high">High</option><option value="urgent">Urgent</option></select></div>
        <div class="field"><label for="pkWhen">Preferred collection time</label><input id="pkWhen" name="scheduled_time" type="datetime-local" min="${local(new Date())}" value="${local(dt)}" required></div>
        <div class="field"><label for="pkNote">Instructions (optional)</label><textarea id="pkNote" name="instructions" rows="3" maxlength="500" placeholder="Access gate details or container handling preferences..."></textarea></div>
        <p class="error" role="alert" hidden style="color:var(--red)"></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Request pickup</button></div>
      </form>`);
    const form = $('form', dialog);
    form.addEventListener('submit', async (e) => {
      e.preventDefault(); const err = $('.error', form);
      try {
        const v = Object.fromEntries(new FormData(form));
        const r = await api('../pickup_request.php', v); toast(`${r.pickup_code} requested.`); close(); await load();
      } catch (x) { err.textContent = x.message; err.hidden = false; }
    });
  }

  function pickupAction(kind, code) {
    const r = S.data.pickups.find((x) => x.code === code); if (!r) return;
    const fail = (x) => { const e = $('.error', dialog); e.textContent = x.message; e.hidden = false; };
    if (kind === 'enroute') { act({ action: 'pickup_enroute', pickup_code: code }).catch((x) => toast(x.message)); return; }
    if (kind === 'cancel') {
      open(`<h2 id="rwDialogTitle">Cancel ${esc(code)}</h2><p class="hint">This closes the request. ${esc(r.bin)} can then get a new one. It stays in the list as Cancelled.</p>
        <p class="error" role="alert" hidden style="color:var(--red)"></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Keep it</button><button type="button" class="pill solid" id="pkGo">Cancel request</button></div>`);
      $('#pkGo').addEventListener('click', () => act({ action: 'pickup_cancel', pickup_code: code }, close).catch(fail));
      return;
    }
    const local = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
    open(`<h2 id="rwDialogTitle">Reschedule ${esc(code)}</h2><p class="hint">A late pickup stops being late once its planned time is in the future.</p>
      <form novalidate>
        <div class="field"><label for="rsWhen">New planned time</label><input id="rsWhen" name="scheduled_time" type="datetime-local" min="${local(new Date())}" value="${esc(String(r.planned).replace(' ', 'T').slice(0, 16))}" required></div>
        <div class="field"><label for="rsPri">Priority level</label><select id="rsPri" name="priority">${['standard', 'high', 'urgent'].map((p) => opt(p, p[0].toUpperCase() + p.slice(1), p === r.priority)).join('')}</select></div>
        <p class="error" role="alert" hidden style="color:var(--red)"></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Reschedule</button></div>
      </form>`);
    const form = $('form', dialog);
    form.addEventListener('submit', (e) => { e.preventDefault(); act({ action: 'pickup_reschedule', pickup_code: code, ...Object.fromEntries(new FormData(form)) }, close).catch(fail); });
  }

  function detail(code) {
    const o = S.data.orders.find((x) => x.code === code); if (!o) return;
    const st = o.status;
    const btn = { scheduled: 'Mark in transit', in_transit: 'Record recipient confirmation' }[st];
    const cls = (i) => (['scheduled', 'in_transit', 'delivered'].indexOf(st) > i ? 'done' : ['scheduled', 'in_transit', 'delivered'].indexOf(st) === i ? 'now' : '');
    open(`<h2 id="rwDialogTitle">${esc(o.code)} <span class="status ${esc(st)}">${STATUS[st]}</span></h2><p class="hint">${esc(o.route)}</p>
      <ol class="lg-steps">
        <li class="${st === 'scheduled' ? 'now' : 'done'}"><span>Scheduled<small>${day(o.date)} • Created by ${esc(o.created_by)}</small></span></li>
        <li class="${cls(1) === 'done' ? 'done' : cls(1)}"><span>In transit<small>${o.in_transit_at ? when(o.in_transit_at) : 'Not left yet'}</small></span></li>
        <li class="${st === 'delivered' ? 'done' : ''}"><span>Recipient confirmed<small>${o.delivered_at ? when(o.delivered_at) : 'Waiting'}</small></span></li>
      </ol>
      <dl class="lg-facts"><div><dt>Batch</dt><dd>${esc(o.ref)}</dd></div><div><dt>Volume</dt><dd>${n(o.liters)} L</dd></div></dl>
      <p class="error" role="alert" hidden style="color:var(--red)"></p>
      <div class="dlg-actions"><button type="button" class="pill" data-close>Close</button>${btn ? `<button type="button" class="pill solid" id="advance">${btn}</button>` : ''}</div>`);
    $('#advance')?.addEventListener('click', async () => {
      try { await act({ action: 'order_advance', id: o.id, status: st }, close); } catch (x) { const e = $('.error', dialog); e.textContent = x.message; e.hidden = false; }
    });
  }

  document.addEventListener('click', async (e) => {
    const rel = e.target.closest('[data-release]');
    if (rel) { rel.disabled = true; try { await act({ action: 'batch_release', id: Number(rel.dataset.release) }); } catch (x) { toast(x.message); rel.disabled = false; } return; }
    const row = e.target.closest('#orderRows tr[data-code]'); if (row) detail(row.dataset.code);
    const pa = e.target.closest('[data-pkact]');
    if (pa) { pickupAction(pa.dataset.pkact, pa.dataset.code); return; }
    const vs = e.target.closest('#viewSeg [data-view]');
    if (vs) { S.view = vs.dataset.view; showView(); return; }
    const pks = e.target.closest('#pkSeg [data-pk]');
    if (pks) { S.pk = pks.dataset.pk; document.querySelectorAll('#pkSeg button').forEach((b) => b.classList.toggle('on', b === pks)); if (S.data) renderPickups(); return; }
    const seg = e.target.closest('#typeSeg [data-type]');
    if (seg) { S.type = seg.dataset.type; document.querySelectorAll('#typeSeg button').forEach((b) => b.classList.toggle('on', b === seg)); if (S.data) render(); }
  });
  $('#newOrder').addEventListener('click', () => S.data && newOrder());
  $('#newPickup').addEventListener('click', () => S.data && newPickup());
  $('#exportBtn').addEventListener('click', () => {
    const p = S.view === 'pickups'; const t = S.view === 'overview' ? $('#taskTable') : p ? $('#pickupTable') : $('#orderTable'); const cell = (c) => `"${c.textContent.replace(/\s+/g, ' ').trim().replace(/"/g, '""')}"`;
    const rows = [...t.querySelectorAll('tr')].filter((r) => !r.querySelector('.empty')).map((r) => [...r.children].map(cell).join(','));
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([`\ufeff${rows.join('\r\n')}`], { type: 'text/csv;charset=utf-8' }));
    a.download = `${S.view === 'overview' ? 'active-tasks' : p ? 'pickups' : 'delivery-orders'}-${new Date().toISOString().slice(0, 10)}.csv`; a.click(); URL.revokeObjectURL(a.href); toast('Export downloaded.');
  });

  load();
})();
