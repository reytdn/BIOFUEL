/* Operator dashboard */
(() => {
  'use strict';
  const { $, esc, num, stamp, icon, html, text, toast, api, live, openModal, closeModal, summary } = window.BL;
  let state; let refresh;

  const bin = (id) => state.bins.find((b) => b.id === id);
  const batch = (id) => state.batches.find((b) => b.id === Number(id));
  const released = () => state.stages.length - 1;
  const DELIVERY = { scheduled: ['Scheduled', 'warn', 'Start trip'], in_transit: ['In transit', '', 'Mark delivered'], delivered: ['Delivered', '', null] };
  const row = (act, id, iconId, title, sub, extra = '') => `<li><button type="button" class="row" data-act="${act}" data-id="${esc(id)}" data-key="${act}-${esc(id)}">
    <span class="icon-box">${icon(iconId)}</span><span class="grow"><b>${esc(title)}</b><small>${esc(sub)}</small></span>${extra}</button></li>`;

  function render(s) {
    state = s;
    const full = s.bins.filter((b) => b.health === 'near_capacity');
    const offline = s.bins.filter((b) => b.health === 'offline');
    const active = s.batches.filter((b) => b.stage < released());
    const open = s.deliveries.filter((d) => d.status !== 'delivered');

    text('#sBins', full.length);
    text('#sBinsNote', full.length ? `${full.map((b) => b.id).join(', ')} reached the threshold` : offline.length ? `${offline.length} bin(s) offline` : 'All bins have room');
    text('#sBatches', active.length);
    const qc = s.batches.filter((b) => b.stage === s.stages.length - 2).length;
    text('#sBatchesNote', qc ? `${qc} in ${s.stages[s.stages.length - 2]}` : `${s.batches.length - active.length} released`);
    text('#sTests', s.tests_failing.length);
    text('#sTestsNote', s.tests_failing.length ? `${s.tests_failing[0].parameter} • ${s.tests_failing[0].batch}` : 'Nothing outside its limit');
    const today = open.filter((d) => d.status === 'in_transit' || d.date <= s.today);
    text('#sDeliveries', today.length);
    text('#sDeliveriesNote', today.length ? `${today[0].code} ${today[0].status === 'in_transit' ? 'in transit' : 'scheduled'}` : `${s.pickups_today} pickup(s) today`);
    text('#sPending', s.pending.length ? `${s.pending.length} waiting` : '');

    html('#binList', s.bins.map((b) => `<li><button type="button" class="row bin-row" data-act="bin" data-id="${esc(b.id)}" data-key="bin-${esc(b.id)}">
      <span><b>${esc(b.id)}</b><small>${esc(b.location)}</small></span>
      <span class="meter"><progress max="100" value="${b.fill_pct}" class="${b.health === 'near_capacity' ? 'warn' : ''}" aria-label="${esc(b.id)} fill level"></progress><b>${b.fill_pct}%</b></span>
      <span class="pill ${b.health === 'near_capacity' ? 'warn' : b.health === 'offline' ? 'bad' : ''}">${esc(b.health_label)}</span></button></li>`).join('') || '<li class="empty">No bins registered.</li>');

    const tasks = [
      ...full.map((b) => row('bin', b.id, 'clipboard', `Pick up ${b.id}`, b.location)),
      ...s.pending.slice(0, 3).map((p) => row('review', p.id, 'droplet', `Verify ${p.code}`, `${p.affiliation} • ${p.bin_code}`)),
      ...s.tests_failing.slice(0, 3).map((t) => `<li><a class="row" href="test.php?code=${encodeURIComponent(t.code)}"><span class="icon-box">${icon('flask')}</span><span class="grow"><b>Review ${esc(t.code)}</b><small>${esc(t.parameter)} • ${esc(t.batch)}</small></span></a></li>`),
      ...open.filter((d) => d.date <= s.today).map((d) => row('delivery', d.id, 'truck', d.status === 'in_transit' ? 'Confirm delivery' : 'Send delivery', `${d.code} • ${d.route}`)),
    ];
    html('#tasks', tasks.join('') || '<li class="empty">All caught up.</li>');

    text('#pipeTotal', `${s.batches.length} batch${s.batches.length === 1 ? '' : 'es'}`);
    html('#pipeline', s.stages.map((name, i) => `<li><button type="button" class="row" data-act="stage" data-id="${i}" data-key="stage-${i}"><span class="grow">${esc(name)}</span><span class="stage-count">${s.batches.filter((b) => b.stage === i).length}</span></button></li>`).join(''));

    html('#pendingList', s.pending.map((p) => row('review', p.id, 'droplet', `${p.code} • ${p.affiliation}`, `${p.donor} • ${p.bin_code} • ${stamp(p.scanned_at)}`, `${((c) => (c ? `<b>${num(c.liters)} L detected</b>` : '<span class="muted">No match yet</span>'))(p.candidates.find((x) => x.id === p.suggested))}<span class="pill">Review</span>`)).join('') || '<li class="empty">No deposits waiting.</li>');

    html('#deliveryList', s.deliveries.map((d) => row('delivery', d.id, 'truck', `${d.code} • ${d.route}`, `${num(d.liters)} L • ${d.date}`, `<span class="pill ${DELIVERY[d.status][1]}">${DELIVERY[d.status][0]}</span>`)).join('') || '<li class="empty">No open deliveries.</li>');
  }

  async function act(body) {
    const r = await api('operator/action.php', body);
    closeModal();
    toast(r.message);
    await refresh();
  }

  const form = (title, content, button, submit, extra = '', cancel = 'Close') => openModal(`<h2 id="modalTitle">${esc(title)}</h2><form novalidate>${content}
    <p class="error" role="alert" hidden></p><div class="actions"><button type="button" class="btn soft" data-close>${esc(cancel)}</button>${extra}${button ? `<button type="submit" class="btn">${esc(button)}</button>` : ''}</div></form>`, { submit });
  const field = (label, attrs) => `<label>${label}<input ${attrs}></label>`;

  const windows = {
    bin(id) {
      const b = bin(id);
      form(b.id, summary([['Site', b.location], ['Volume', `${num(b.volume_l)} / ${num(b.capacity_l)} L`], ['Fill level', `${b.fill_pct}%`], ['Temperature', `${num(b.temperature_c)} °C`], ['Water content', `${num(b.moisture_pct, 2)} %`], ['Status', b.health_label]]),
        b.volume_l > 0 ? 'Log pickup' : null, () => act({ action: 'pickup', bin_code: b.id }));
    },
    'pickup-choose'() {
      const ready = state.bins.filter((b) => b.volume_l > 0).sort((a, b) => b.fill_pct - a.fill_pct);
      if (!ready.length) return toast('All bins are empty.');
      form('Log pickup', `<label>BIN<select name="bin_code">${ready.map((b) => `<option value="${esc(b.id)}">${esc(b.id)} • ${num(b.volume_l)} L (${b.fill_pct}%)</option>`).join('')}</select></label><p class="muted">Confirm after the oil is collected. The bin volume resets to zero.</p>`,
        'Confirm pickup', (v) => act({ action: 'pickup', bin_code: v.bin_code }));
    },
    review(id) {
      const p = state.pending.find((x) => x.id === Number(id));
      if (!p) return;
      const when = (c) => (c.offset_min === 0 ? 'at the scan' : c.offset_min > 0 ? `${c.offset_min} min after the scan` : `${-c.offset_min} min before the scan`);
      const anyFree = p.candidates.some((c) => c.free);
      const options = p.candidates.map((c) => `<label class="cand ${c.free ? '' : 'taken'}"><input type="radio" name="deposit_id" value="${c.id}" ${c.id === p.suggested ? 'checked' : ''} ${c.free ? '' : 'disabled'}>
        <span class="grow"><b>${num(c.liters)} L</b><small>${esc(stamp(c.detected_at))} • ${when(c)}</small></span>
        ${c.free ? '<span class="pill">Available</span>' : `<span class="pill warn">${esc(c.taken_by)}</span>`}</label>`).join('');
      openModal(`<h2 id="modalTitle">Verify ${esc(p.code)}</h2>${summary([['Donor', `${p.donor} • ${p.affiliation}`], ['Smart bin', p.bin_code], ['QR scanned', stamp(p.scanned_at)]])}
        <form novalidate>
          <p class="muted">Deposits the ${esc(p.bin_code)} sensor detected around this scan. Pick the one this donor poured; its volume sets the points.</p>
          ${options ? `<div class="cands">${options}</div>` : '<p class="empty">Nothing was detected at this bin near the scan yet. Wait for the sensor, or reject the scan if no oil was poured.</p>'}
          <p class="error" role="alert" hidden></p>
          <div class="actions"><button type="submit" class="btn danger" value="reject">Reject</button><button type="submit" class="btn" value="verify" ${anyFree ? '' : 'disabled'}>Verify and credit</button></div></form>`, {
        submit: (v, button) => {
          if (button?.value === 'reject') return act({ action: 'reject', id: p.id });
          if (!v.deposit_id) throw new Error('Select the detected deposit that matches this scan.');
          return act({ action: 'verify', id: p.id, deposit_id: Number(v.deposit_id) });
        },
      });
    },
    batch(id) {
      const b = batch(id);
      const info = summary([['Stage', state.stages[b.stage]], ['Volume', `${num(b.liters * 0.915)} kg`], ['Last update', stamp(b.updated_at)]]);
      form(b.code, info + (b.stage === released() - 1 && !state.can_release ? '<p class="muted">The Admin gives final approval before release.</p>' : ''), b.stage < released() && !(b.stage === released() - 1 && !state.can_release) ? `Move to ${state.stages[b.stage + 1]}` : null, () => act({ action: 'batch_advance', id: b.id, stage: b.stage }));
    },
    stage(i) {
      const list = state.batches.filter((b) => b.stage === Number(i));
      openModal(`<h2 id="modalTitle">${esc(state.stages[i])}</h2><ul class="rows">${list.map((b) => row('batch', b.id, 'flask', b.code, `${num(b.liters * 0.915)} kg`)).join('') || '<li class="empty">No batches in this stage.</li>'}</ul><div class="actions"><button type="button" class="btn soft" data-close>Close</button></div>`);
    },
    'batch-new'() {
      const pickups = state.pickups || [];
      if (!pickups.length) { form('New batch', '<p class="muted">No collected pickup has oil left to put in a batch. Log a pickup first.</p>', null, () => {}); return; }
      const left = (p) => `${num(p.remaining)} L left`;
      const row = (i) => `<div class="source-row"><label>${i === 0 ? 'LINKED PICKUP *' : 'ANOTHER PICKUP'}<select name="pickup${i}">${i === 0 ? '' : '<option value="">None</option>'}${
        pickups.map((p) => `<option value="${p.id}">${esc(p.code)} • ${esc(p.bin_code)} • ${left(p)}</option>`).join('')}</select></label>
        <label>LITERS TAKEN<input name="liters${i}" type="number" step="0.01" min="0.01" inputmode="decimal"></label></div>`;
      form('New batch', `<div class="form-grid">
          <label>BATCH ID<input value="${esc(state.next_batch_code)}" disabled></label>
          <label>DATE CONVERTED *<input name="date" type="date" max="${esc(state.today)}" value="${esc(state.today)}" required></label>
          <div class="full" id="pickupRows">${row(0)}</div>
          <button type="button" class="link-btn full" id="addPickup">+ Add another pickup</button>
          <label class="full">STARTING UCO (LITERS)<input id="startUco" disabled placeholder="Total of the pickups above"></label>
        </div>`, 'Create batch', (v) => {
          const sources = [];
          for (let i = 0; i < 10; i++) if (v[`pickup${i}`]) sources.push({ pickup_id: Number(v[`pickup${i}`]), liters: v[`liters${i}`] });
          return act({ action: 'batch_new', date: v.date, sources });
        }, '', 'Cancel');
      let n = 1;
      const rows = () => [...Array(n).keys()];
      const byId = (id) => pickups.find((p) => String(p.id) === String(id));
      const total = () => rows().reduce((s, i) => s + (Number($(`input[name=liters${i}]`).value) || 0), 0);
      const refresh = () => { $('#startUco').value = total() ? `${Math.round(total() * 100) / 100}` : ''; };
      // choosing a pickup fills in all of its remaining oil; the operator can lower it
      const pick = (i) => {
        const p = byId($(`select[name=pickup${i}]`).value), box = $(`input[name=liters${i}]`);
        box.max = p ? p.remaining : ''; box.value = p ? p.remaining : ''; box.disabled = !p; refresh();
      };
      const wire = (i) => { $(`select[name=pickup${i}]`).addEventListener('change', () => pick(i)); $(`input[name=liters${i}]`).addEventListener('input', refresh); pick(i); };
      wire(0);
      $('#addPickup').addEventListener('click', () => {
        if (n >= 10) return;
        $('#pickupRows').insertAdjacentHTML('beforeend', row(n)); wire(n++);
        if (n >= 10) $('#addPickup').hidden = true;
      });
    },
    delivery(id) {
      const d = state.deliveries.find((x) => x.id === Number(id));
      form(d.code, summary([['Route', d.route], ['Volume', `${num(d.liters)} L`], ['Date', d.date], ['Status', DELIVERY[d.status][0]]]), (d.status === 'in_transit' ? 'Record recipient confirmation' : DELIVERY[d.status][2]), () => act({ action: 'delivery_advance', id: d.id, status: d.status }));
    },
  };

  document.addEventListener('click', (e) => {
    const t = e.target.closest('[data-act]');
    if (t && state) windows[t.dataset.act]?.(t.dataset.id);
  });
  refresh = live('operator/state.php', render);
})();
