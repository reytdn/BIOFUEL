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
  const S = { type: 'all', data: null, json: '', timer: null };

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

  function render() {
    const d = S.data; const st = d.stats;
    $('#stScheduled').textContent = st.scheduled;
    $('#stScheduledNote').textContent = st.next ? `${st.next} • ${day(st.next_date)}` : 'Nothing scheduled';
    $('#stTransit').textContent = st.in_transit;
    const t = d.orders.find((o) => o.status === 'in_transit');
    $('#stTransitNote').textContent = t ? t.code : 'Nothing on the road';
    $('#stDelivered').textContent = st.delivered_month;
    $('#stRelease').textContent = st.awaiting_release;

    const rows = d.orders.filter((o) => S.type === 'all' || o.type === S.type);
    $('#orderRows').innerHTML = rows.map((o) => `<tr data-code="${esc(o.code)}"><td class="code">${esc(o.code)}</td><td>${o.type === 'inbound' ? 'Inbound' : 'Outbound'}</td><td>${esc(o.route)}</td><td>${esc(o.ref)}</td><td>${day(o.date)}</td><td>${esc(o.created_by)}</td><td><span class="status ${esc(o.status)}">${STATUS[o.status]}</span></td></tr>`).join('')
      || '<tr><td colspan="7" class="empty">No delivery orders yet.</td></tr>';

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
    open(`<h2 id="rwDialogTitle">Create delivery order</h2><p class="hint">Operators see it straight away.</p>
      <form novalidate>
        <div class="seg-radio"><label><input type="radio" name="type" value="inbound" checked>Inbound</label><label><input type="radio" name="type" value="outbound">Outbound</label></div>
        <div class="field"><label id="refLabel" for="ref">Bin</label><select id="ref" name="reference"></select></div>
        <div class="field"><label for="dest">Destination</label><select id="dest" name="destination"></select></div>
        <div class="field"><label for="date">Date</label><input id="date" name="date" type="date" min="${esc(d.today)}" value="${esc(d.today)}" required></div>
        <p class="error" role="alert" hidden style="color:var(--red)"></p>
        <div class="dlg-actions"><button type="button" class="pill" data-close>Cancel</button><button type="submit" class="pill solid">Create order</button></div>
      </form>`);
    const form = $('form', dialog);
    const type = () => form.elements.type.value;
    const sync = () => {
      const inb = type() === 'inbound';
      $('#refLabel').textContent = inb ? 'Bin' : 'Released batch';
      form.elements.reference.innerHTML = inb ? d.bins.map((b) => opt(b.code, `${b.code} • ${b.location}`)).join('') : (d.released.map((b) => opt(b.code, `${b.code} • ${n(b.liters)} L`)).join('') || opt('', 'No released batch yet'));
      form.elements.destination.innerHTML = inb ? opt(d.hub, d.hub) : d.recipients.map((r) => opt(r, r)).join('');
      form.elements.destination.disabled = inb;
    };
    form.addEventListener('change', (e) => { if (e.target.name === 'type') sync(); });
    sync();
    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      const v = Object.fromEntries(new FormData(form)); const err = $('.error', form);
      try { await act({ action: 'order_new', ...v }, close); } catch (x) { err.textContent = x.message; err.hidden = false; }
    });
  }

  function detail(code) {
    const o = S.data.orders.find((x) => x.code === code); if (!o) return;
    const out = o.type === 'outbound'; const st = o.status;
    const btn = { scheduled: 'Mark in transit', in_transit: out ? 'Record recipient confirmation' : 'Mark delivered' }[st];
    const cls = (i) => (['scheduled', 'in_transit', 'delivered'].indexOf(st) > i ? 'done' : ['scheduled', 'in_transit', 'delivered'].indexOf(st) === i ? 'now' : '');
    open(`<h2 id="rwDialogTitle">${esc(o.code)} <span class="status ${esc(st)}">${STATUS[st]}</span></h2><p class="hint">${out ? 'Outbound' : 'Inbound'} • ${esc(o.route)}</p>
      <ol class="lg-steps">
        <li class="${st === 'scheduled' ? 'now' : 'done'}"><span>Scheduled<small>${day(o.date)} • Created by ${esc(o.created_by)}</small></span></li>
        <li class="${cls(1) === 'done' ? 'done' : cls(1)}"><span>In transit<small>${o.in_transit_at ? when(o.in_transit_at) : 'Not left yet'}</small></span></li>
        <li class="${st === 'delivered' ? 'done' : ''}"><span>${out ? 'Recipient confirmed' : 'Delivered to hub'}<small>${o.delivered_at ? when(o.delivered_at) : 'Waiting'}</small></span></li>
      </ol>
      <dl class="lg-facts"><div><dt>${out ? 'Batch' : 'Bin'}</dt><dd>${esc(o.ref)}</dd></div><div><dt>Volume</dt><dd>${n(o.liters)} L</dd></div></dl>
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
    const seg = e.target.closest('#typeSeg [data-type]');
    if (seg) { S.type = seg.dataset.type; document.querySelectorAll('#typeSeg button').forEach((b) => b.classList.toggle('on', b === seg)); if (S.data) render(); }
  });
  $('#newOrder').addEventListener('click', () => S.data && newOrder());
  $('#exportBtn').addEventListener('click', () => {
    const t = $('#orderTable'); const cell = (c) => `"${c.textContent.replace(/\s+/g, ' ').trim().replace(/"/g, '""')}"`;
    const rows = [...t.querySelectorAll('tr')].filter((r) => !r.querySelector('.empty')).map((r) => [...r.children].map(cell).join(','));
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([`\ufeff${rows.join('\r\n')}`], { type: 'text/csv;charset=utf-8' }));
    a.download = `delivery-orders-${new Date().toISOString().slice(0, 10)}.csv`; a.click(); URL.revokeObjectURL(a.href); toast('Export downloaded.');
  });

  load();
})();
