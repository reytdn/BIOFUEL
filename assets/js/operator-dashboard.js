/* Operator dashboard */
(() => {
  'use strict';
  const { $, esc, num, stamp, icon, html, text, toast, api, live, openModal, closeModal, summary } = window.BL;
  let state; let refresh;

  const bin = (id) => state.bins.find((b) => b.id === id);
  const batch = (id) => state.batches.find((b) => b.id === Number(id));
  const released = () => state.stages.length - 1;
  const needsFfa = (b) => b.stage === state.ffa_stage && b.ffa_pct === null;
  const DELIVERY = { scheduled: ['Scheduled', 'warn', 'Start trip'], in_transit: ['In transit', '', 'Mark delivered'], delivered: ['Delivered', '', null] };
  const row = (act, id, iconId, title, sub, extra = '') => `<li><button type="button" class="row" data-act="${act}" data-id="${esc(id)}" data-key="${act}-${esc(id)}">
    <span class="icon-box">${icon(iconId)}</span><span class="grow"><b>${esc(title)}</b><small>${esc(sub)}</small></span>${extra}</button></li>`;

  function render(s) {
    state = s;
    const full = s.bins.filter((b) => b.health === 'near_capacity');
    const offline = s.bins.filter((b) => b.health === 'offline');
    const active = s.batches.filter((b) => b.stage < released());
    const open = s.deliveries.filter((d) => d.status !== 'delivered');
    const waitingFfa = s.batches.filter(needsFfa);

    text('#sBins', full.length);
    text('#sBinsNote', full.length ? `${full.map((b) => b.id).join(', ')} reached the threshold` : offline.length ? `${offline.length} bin(s) offline` : 'All bins have room');
    text('#sPending', s.pending.length);
    text('#sPendingNote', s.pending.length ? `Oldest: ${s.pending[0].code}` : 'Nothing waiting');
    text('#sBatches', active.length);
    text('#sBatchesNote', waitingFfa.length ? `${waitingFfa.length} awaiting an FFA result` : `${s.batches.length - active.length} released`);
    text('#sDeliveries', open.length);
    text('#sDeliveriesNote', `${open.filter((d) => d.status === 'in_transit').length} in transit • ${s.pickups_today} pickup(s) today`);

    html('#binList', s.bins.map((b) => `<li><button type="button" class="row bin-row" data-act="bin" data-id="${esc(b.id)}" data-key="bin-${esc(b.id)}">
      <span><b>${esc(b.id)}</b><small>${esc(b.location)}</small></span>
      <span class="meter"><progress max="100" value="${b.fill_pct}" class="${b.health === 'near_capacity' ? 'warn' : ''}" aria-label="${esc(b.id)} fill level"></progress><b>${b.fill_pct}%</b></span>
      <span class="pill ${b.health === 'near_capacity' ? 'warn' : b.health === 'offline' ? 'bad' : ''}">${esc(b.health_label)}</span></button></li>`).join('') || '<li class="empty">No bins registered.</li>');

    const tasks = [
      ...full.map((b) => row('bin', b.id, 'clipboard', `Pick up ${b.id}`, b.location)),
      ...s.pending.slice(0, 3).map((p) => row('review', p.id, 'droplet', `Verify ${p.code}`, `${p.affiliation} • ${num(p.liters)} L`)),
      ...waitingFfa.map((b) => row('batch', b.id, 'flask', 'Enter FFA titration', `${b.code} • feedstock test`)),
      ...open.filter((d) => d.date <= s.today).map((d) => row('delivery', d.id, 'truck', d.status === 'in_transit' ? 'Confirm delivery' : 'Send delivery', `${d.code} • ${d.destination}`)),
    ];
    html('#tasks', tasks.join('') || '<li class="empty">All caught up.</li>');

    text('#pipeTotal', `${s.batches.length} batch${s.batches.length === 1 ? '' : 'es'}`);
    html('#pipeline', s.stages.map((name, i) => `<li><button type="button" class="row" data-act="stage" data-id="${i}" data-key="stage-${i}"><span class="grow">${esc(name)}</span><span class="stage-count">${s.batches.filter((b) => b.stage === i).length}</span></button></li>`).join(''));

    html('#pendingList', s.pending.map((p) => row('review', p.id, 'droplet', `${p.code} • ${p.affiliation}`, `${p.donor} • ${p.bin_id} • ${stamp(p.created_at)}`, `<b>${num(p.liters)} L</b><span class="pill">Review</span>`)).join('') || '<li class="empty">No deposits waiting.</li>');

    html('#deliveryList', s.deliveries.map((d) => row('delivery', d.id, 'truck', `${d.code} • ${d.destination}`, `${num(d.liters)} L • ${d.date}`, `<span class="pill ${DELIVERY[d.status][1]}">${DELIVERY[d.status][0]}</span>`)).join('') || '<li class="empty">No open deliveries.</li>');
  }

  async function act(body) {
    const r = await api('operator/action.php', body);
    closeModal();
    toast(r.message);
    await refresh();
  }

  const form = (title, content, button, submit, extra = '') => openModal(`<h2 id="modalTitle">${esc(title)}</h2><form novalidate>${content}
    <p class="error" role="alert" hidden></p><div class="actions"><button type="button" class="btn soft" data-close>Close</button>${extra}${button ? `<button type="submit" class="btn">${esc(button)}</button>` : ''}</div></form>`, { submit });
  const field = (label, attrs) => `<label>${label}<input ${attrs}></label>`;

  const windows = {
    bin(id) {
      const b = bin(id);
      form(b.id, summary([['Site', b.location], ['Volume', `${num(b.volume_l)} / ${num(b.capacity_l)} L`], ['Fill level', `${b.fill_pct}%`], ['Temperature', `${num(b.temperature_c)} °C`], ['Water content', `${num(b.moisture_pct, 2)} %`], ['Status', b.health_label]]),
        b.volume_l > 0 ? 'Log pickup' : null, () => act({ action: 'pickup', bin_id: b.id }));
    },
    'pickup-choose'() {
      const ready = state.bins.filter((b) => b.volume_l > 0).sort((a, b) => b.fill_pct - a.fill_pct);
      if (!ready.length) return toast('All bins are empty.');
      form('Log pickup', `<label>BIN<select name="bin_id">${ready.map((b) => `<option value="${esc(b.id)}">${esc(b.id)} • ${num(b.volume_l)} L (${b.fill_pct}%)</option>`).join('')}</select></label><p class="muted">Confirm after the oil is collected. The bin volume resets to zero.</p>`,
        'Confirm pickup', (v) => act({ action: 'pickup', bin_id: v.bin_id }));
    },
    review(id) {
      const p = state.pending.find((x) => x.id === Number(id));
      if (!p) return;
      openModal(`<h2 id="modalTitle">Verify ${esc(p.code)}</h2>${summary([['Donor', `${p.donor} • ${p.affiliation}`], ['Smart bin', p.bin_id], ['Submitted', stamp(p.created_at)], ['Donor estimate', `${num(p.liters)} L`]])}
        <form novalidate>${field('MEASURED LITERS', `name="liters" type="number" step="0.1" min="0.1" value="${p.liters}"`)}<p class="error" role="alert" hidden></p>
        <div class="actions"><button type="submit" class="btn danger" value="reject">Reject</button><button type="submit" class="btn" value="verify">Verify and credit</button></div></form>`, {
        submit: (v, button) => act(button?.value === 'reject' ? { action: 'reject', id: p.id } : { action: 'verify', id: p.id, liters: v.liters }),
      });
    },
    batch(id) {
      const b = batch(id);
      const info = summary([['Stage', state.stages[b.stage]], ['Volume', `${num(b.liters)} L`], ['FFA result', b.ffa_pct === null ? 'Not entered' : `${num(b.ffa_pct, 2)} %`], ['Last update', stamp(b.updated_at)]]);
      if (needsFfa(b)) return form(b.code, info + field('FFA TITRATION RESULT (%)', 'name="ffa" type="number" step="0.01" min="0" max="100" required'), 'Save result', (v) => act({ action: 'batch_ffa', id: b.id, ffa: v.ffa }));
      form(b.code, info, b.stage < released() ? `Move to ${state.stages[b.stage + 1]}` : null, () => act({ action: 'batch_advance', id: b.id, stage: b.stage }));
    },
    stage(i) {
      const list = state.batches.filter((b) => b.stage === Number(i));
      openModal(`<h2 id="modalTitle">${esc(state.stages[i])}</h2><ul class="rows">${list.map((b) => row('batch', b.id, 'flask', b.code, `${num(b.liters)} L${needsFfa(b) ? ' • needs FFA result' : ''}`)).join('') || '<li class="empty">No batches in this stage.</li>'}</ul><div class="actions"><button type="button" class="btn soft" data-close>Close</button></div>`);
    },
    'batch-new'() { form('New batch', field('FEEDSTOCK VOLUME (LITERS)', 'name="liters" type="number" step="0.1" min="1" required'), 'Create batch', (v) => act({ action: 'batch_new', liters: v.liters })); },
    delivery(id) {
      const d = state.deliveries.find((x) => x.id === Number(id));
      form(d.code, summary([['Destination', d.destination], ['Volume', `${num(d.liters)} L`], ['Date', d.date], ['Status', DELIVERY[d.status][0]]]), DELIVERY[d.status][2], () => act({ action: 'delivery_advance', id: d.id, status: d.status }));
    },
    'delivery-new'() {
      form('New delivery', field('DESTINATION', 'name="destination" maxlength="100" required') + field('VOLUME (LITERS)', 'name="liters" type="number" step="0.1" min="1" required') + field('DATE', `name="date" type="date" min="${state.today}" value="${state.today}"`),
        'Schedule', (v) => act({ action: 'delivery_new', ...v }));
    },
  };

  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-act]');
    if (t && state) windows[t.dataset.act]?.(t.dataset.id);
  });
  refresh = live('operator/state.php', render);
})();
