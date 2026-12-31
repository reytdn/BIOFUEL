/* Operator pages: windows, actions, row links, CSV export and the bin chart */
(() => {
  'use strict';
  const { $, $$, esc, num, toast, api, openModal, closeModal } = window.BL;
  const data = JSON.parse(($('#pageData') || {}).textContent || '{}');

  /* Show the message from the action that reloaded this page */
  const pending = sessionStorage.getItem('blToast');
  if (pending) { sessionStorage.removeItem('blToast'); toast(pending); }

  async function act(body) {
    const r = await api('operator/action.php', body);
    sessionStorage.setItem('blToast', r.message);
    location.reload();
  }
  const busy = async (btn, fn) => { btn.disabled = true; try { await fn(); } catch (e) { toast(e.message); btn.disabled = false; } };

  const form = (title, content, button, submit, wide = false) => {
    openModal(`<h2 id="modalTitle">${esc(title)}</h2><form novalidate>${content}<p class="error" role="alert" hidden></p>
      <div class="actions"><button type="button" class="btn soft" data-close>Cancel</button><button type="submit" class="btn">${esc(button)}</button></div></form>`, { submit });
    if (wide) $('#dialog').classList.add('wide'); else $('#dialog').classList.remove('wide');
  };
  const opt = (v, t, sel) => `<option value="${esc(v)}" ${sel ? 'selected' : ''}>${esc(t)}</option>`;

  const windows = {
    pickup(el) {
      const bins = (data.bins || []).filter((b) => b.volume_l > 0);
      if (!bins.length) return toast('All bins are empty.');
      const pre = el.dataset.bin && bins.find((b) => b.code === el.dataset.bin) ? el.dataset.bin : bins.sort((a, b) => b.fill_pct - a.fill_pct)[0].code;
      const code = el.dataset.code || '';   // set when the row's own Log pickup button was used: that exact request is completed
      const shown = code ? bins.filter((b) => b.code === el.dataset.bin) : bins;
      if (code && !shown.length) return toast(`${el.dataset.bin} is already empty.`);
      form(code ? `Log pickup ${code}` : 'Record a collection', `<label>BIN<select name="bin_code">${shown.map((b) => opt(b.code, `${b.code} • ${b.location}`, b.code === pre)).join('')}</select></label>
        <label>COLLECTED WEIGHT (KG)<input name="weight_kg" type="number" step="0.1" min="0.1" required></label>
        <label>NOTE<input name="note" type="text" maxlength="255" placeholder="Optional note"></label>
        <label class="check"><input type="checkbox" name="emptied" checked><span class="grow">Bin emptied completely</span></label>
        <p class="hint" id="pickupHint"></p>`, 'Log pickup',
        (v) => act({ action: 'pickup', ...v, emptied: !!$('input[name=emptied]').checked, pickup_code: code }));
      const sel = $('select[name=bin_code]'); const w = $('input[name=weight_kg]');
      const tick = $('input[name=emptied]'); const hint = $('#pickupHint');
      const level = () => bins.find((x) => x.code === sel.value);
      const note = () => {
        const b = level(); if (!b) return;
        const kg = Number(w.value) || 0, left = Math.max(0, b.weight_kg - kg);
        hint.textContent = tick.checked ? `Filled in from the bin's reading (${b.weight_kg.toFixed(1)} kg). The bin resets to empty.`
          : `About ${num(left / 0.915)} L (${left.toFixed(1)} kg) stays in the bin.`;
      };
      const fill = () => { const b = level(); w.value = b ? b.weight_kg.toFixed(1) : ''; tick.checked = true; note(); };
      // weighing less than the bin holds is a partial pickup: untick "emptied" (the operator can tick it again)
      w.addEventListener('input', () => { const b = level(); if (b) tick.checked = Number(w.value) >= b.weight_kg - 0.05; note(); });
      tick.addEventListener('change', note);
      sel.addEventListener('change', fill); fill();
    },
    'pickup-enroute'(el) { busy(el, () => act({ action: 'pickup_enroute', pickup_code: el.dataset.code })); },
    'pickup-reschedule'(el) {
      const local = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      form(`Reschedule ${el.dataset.code}`, `<label>NEW PLANNED TIME<input name="scheduled_time" type="datetime-local" min="${local(new Date())}" value="${esc(el.dataset.when)}" required></label>
        <label>PRIORITY LEVEL<select name="priority">${['standard', 'high', 'urgent'].map((p) => opt(p, p[0].toUpperCase() + p.slice(1), p === el.dataset.priority)).join('')}</select></label>
        <p class="hint">A late pickup stops being late once its planned time is in the future.</p>`, 'Reschedule',
        (v) => act({ action: 'pickup_reschedule', pickup_code: el.dataset.code, ...v }));
    },
    'pickup-cancel'(el) {
      form(`Cancel ${el.dataset.code}`, '<p class="muted">This closes the request. The bin can then get a new one. It stays in the list as Cancelled.</p>', 'Cancel request',
        () => act({ action: 'pickup_cancel', pickup_code: el.dataset.code }));
    },
    'pickup-request'(el) {
      const bins = data.bins || [];
      const open = new Set(data.open_bins || []);
      const dt = new Date(); dt.setHours(17, 0, 0, 0); if (dt <= new Date()) { dt.setDate(dt.getDate() + 1); dt.setHours(9, 0, 0, 0); }
      const local = (x) => new Date(x.getTime() - x.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
      const pre = el.dataset.bin && bins.find((b) => b.code === el.dataset.bin && !open.has(b.code)) ? el.dataset.bin : (bins.find((b) => !open.has(b.code)) || {}).code;
      form('Request pickup', `<label>BIN<select name="bin_code">${bins.map((b) => `<option value="${esc(b.code)}" ${open.has(b.code) ? 'disabled' : ''} ${b.code === pre ? 'selected' : ''}>${esc(b.code)} • ${esc(b.location)}${open.has(b.code) ? ' (open request)' : ''}</option>`).join('')}</select></label>
        ${bins.every((b) => open.has(b.code)) ? '<p class="hint">Every bin already has an open pickup request.</p>' : ''}
        <label>PRIORITY LEVEL<select name="priority"><option value="standard">Standard</option><option value="high">High</option><option value="urgent">Urgent</option></select></label>
        <label>PREFERRED COLLECTION TIME<input name="scheduled_time" type="datetime-local" min="${local(new Date())}" value="${local(dt)}" required></label>
        <label>INSTRUCTIONS (OPTIONAL)<textarea name="instructions" rows="3" maxlength="500" placeholder="Access gate details or container handling preferences..."></textarea></label>`, 'Request pickup',
        async (v) => { const r = await api('pickup_request.php', v); sessionStorage.setItem('blToast', `${r.pickup_code} requested.`); location.reload(); });
    },
    'bin-status'(el) { busy(el, () => act({ action: 'bin_status', bin_code: el.dataset.bin, status: el.dataset.status })); },
    'batch-new'() {
      const pickups = data.pickups || [];
      if (!pickups.length) { toast('No collected pickup has oil left to put in a batch. Log a pickup first.'); return; }
      const left = (p) => `${num(p.remaining)} L left`;
      const row = (i) => `<div class="source-row"><label>${i === 0 ? 'LINKED PICKUP *' : 'ANOTHER PICKUP'}<select name="pickup${i}">${i === 0 ? '' : '<option value="">None</option>'}${
        pickups.map((p) => `<option value="${p.id}">${esc(p.code)} • ${esc(p.bin_code)} • ${left(p)}</option>`).join('')}</select></label>
        <label>LITERS TAKEN<input name="liters${i}" type="number" step="0.01" min="0.01" inputmode="decimal"></label></div>`;
      form('New batch', `<div class="form-grid">
          <label>BATCH ID<input value="${esc(data.next_batch_code)}" disabled></label>
          <label>DATE CONVERTED *<input name="date" type="date" max="${esc(data.today)}" value="${esc(data.today)}" required></label>
          <div class="full" id="pickupRows">${row(0)}</div>
          <button type="button" class="link-btn full" id="addPickup">+ Add another pickup</button>
          <label class="full">STARTING UCO (LITERS)<input id="startUco" disabled placeholder="Total of the pickups above"></label>
        </div>`, 'Create batch', (v) => {
          const sources = [];
          for (let i = 0; i < 10; i++) if (v[`pickup${i}`]) sources.push({ pickup_id: Number(v[`pickup${i}`]), liters: v[`liters${i}`] });
          return act({ action: 'batch_new', date: v.date, sources });
        });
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
    'batch-process'() {
      const v = data.process || {}, rg = data.reagents || {};
      const f = (n, label, extra = '') => `<label>${label}<input name="${n}" type="number" step="any" min="0" inputmode="decimal" value="${esc(v[n] ?? '')}" ${extra}></label>`;
      const pick = (n, kind) => `<select name="${n}">${(rg[kind] || []).map((r) => opt(r, r, r === v[n])).join('')}</select>`;
      const step = (x, title, trans) => `<p class="label full">${title}</p>
        <label>CATALYST${pick(`${x}_catalyst`, 'catalyst')}</label>${f(`${x}_catalyst_amt`, 'CATALYST (G)')}
        <label>ALCOHOL${pick(`${x}_alcohol`, 'alcohol')}</label>${f(`${x}_alcohol_amt`, 'ALCOHOL (L)')}
        ${f(`${x}_temp`, 'TEMPERATURE (°C)')}${f(`${x}_time`, 'TIME (MIN)')}${f(`${x}_ratio`, 'MOLAR RATIO')}${f(`${x}_agit`, 'AGITATION (RPM)')}
        ${trans ? f(`${x}_settle`, 'SETTLING (H)') : f(`${x}_ffa`, 'FFA AFTER THIS STEP (%)')}`;
      form(`Record process • ${data.code}`, `<div class="form-grid">
        <label class="full">APPEARANCE OF THE OIL<input name="appearance" maxlength="80" value="${esc(v.appearance || '')}" placeholder="e.g. Dark brown, clear"></label>
        ${step('e', 'ESTERIFICATION (skip it if the oil\'s FFA is under the limit)', false)}${step('t', 'TRANSESTERIFICATION', true)}
        <p class="label full">OUTPUT</p>${f('biodiesel', 'BIODIESEL YIELD (KG)')}${f('glycerol', 'GLYCEROL YIELD (KG)')}</div>
        <p class="muted">Leave a step empty if it was not done. Post-lab FFA is a test result: add it with Add test result.</p>`, 'Save process', async (vals) => {
        const r = await api('operator/action.php', { action: 'batch_process', code: data.code, ...vals });
        sessionStorage.setItem('blToast', r.message); location.reload();
      }, true);
    },
    'batch-advance'(el) { busy(el, () => act({ action: 'batch_advance', id: Number(el.dataset.id), stage: Number(el.dataset.stage) })); },
    'test-new'(el) {
      const batches = data.batches || [];
      const code = el.dataset.batch || '';
      if (!batches.length && !code) return toast('Create a batch first.');
      const list = code && !batches.find((b) => b.code === code) ? [{ code }, ...batches] : batches;
      const cats = ['Feedstock', 'Biodiesel', 'Engine', 'Emissions'];
      form('New test result', `<div class="field-grid">
          <label>BATCH<select name="batch_code">${list.map((b) => opt(b.code, b.code, b.code === code)).join('')}</select></label>
          <label>CATEGORY<select name="category">${cats.map((c) => opt(c, c)).join('')}</select></label>
          <label id="blendRow" hidden>BLEND<select name="blend">${['B5', 'B10', 'B20', 'B100'].map((b) => opt(b, b, b === 'B100')).join('')}</select></label>
          <label class="full">PARAMETER<input name="parameter" maxlength="80" required placeholder="e.g. Free fatty acid (FFA)"></label>
          <label>RESULT<input name="result" type="number" step="any" required></label>
          <label>UNIT<input name="unit" maxlength="20" required placeholder="e.g. %"></label>
          <label>LIMIT<input name="limit" type="number" step="any" required></label>
          <label>LIMIT IS<select name="limit_type"><option value="max">At most (must not exceed)</option><option value="min">At least (must reach)</option></select></label>
          <label>METHOD<input name="method" maxlength="80" required placeholder="e.g. AOCS Ca 5a-40"></label>
          <label>STANDARD<input name="standard" maxlength="40" required placeholder="e.g. ASTM D6751 or Custom"></label>
        </div><p class="hint">Pass or Fail is worked out from the result and the limit. The limit uses the result's unit.</p>`, 'Save and link to batch',
        (v) => act({ action: 'test_save', ...v, limit_unit: v.unit }), true);
      const cat = $('select[name=category]');
      const sync = () => { $('#blendRow').hidden = cat.value === 'Feedstock'; };
      cat.addEventListener('change', sync); sync();
    },
    'order-new'(el) {
      const rel = data.released || [];
      const code = el.dataset.batch || '';
      form('Create delivery order', `<span class="label">RELEASED BATCHES</span><div id="refList"></div>
        <p class="hint">One order can deliver several released batches to the same recipient.</p>
        <label>RECIPIENT<select name="destination"></select></label>
        <label>DATE<input name="date" type="date" min="${esc(data.today)}" value="${esc(data.today)}" required></label>`, 'Create order', (v) => {
        const references = $$('input[name=reference]:checked').map((i) => i.value);
        if (!references.length) throw new Error('Tick at least one released batch.');
        return act({ action: 'delivery_new', references, destination: v.destination, date: v.date });
      });
      $('#refList').innerHTML = rel.map((b) => `<label class="check"><input type="checkbox" name="reference" value="${esc(b.code)}" ${b.code === code ? 'checked' : ''}><span class="grow"><b>${esc(b.code)}</b></span><b>${num(b.liters)} L</b></label>`).join('') || '<p class="empty">No released batch yet.</p>';
      $('select[name=destination]').innerHTML = (data.recipients || []).map((r) => opt(r, r)).join('');
    },
    'order-advance'(el) { busy(el, () => act({ action: 'delivery_advance', id: Number(el.dataset.id), status: el.dataset.status })); },
    read(el) { busy(el, () => act({ action: 'notifications_read', id: Number(el.dataset.id) })); },
    'read-all'(el) { busy(el, () => act({ action: 'notifications_read' })); },
  };

  /* Remark on a test record */
  document.addEventListener('submit', async (e) => {
    const f = e.target.closest('#remarkForm');
    if (!f) return;
    e.preventDefault();
    const error = $('.error', f); const btn = $('button[type=submit]', f);
    error.hidden = true; btn.disabled = true;
    try { await act({ action: 'test_remark', id: Number(f.dataset.id), body: f.elements.body.value }); }
    catch (err) { error.textContent = err.message; error.hidden = false; btn.disabled = false; }
  });

  document.addEventListener('click', (e) => {
    const op = e.target.closest('[data-op]');
    if (op) { windows[op.dataset.op]?.(op); return; }
    const ex = e.target.closest('[data-export]');
    if (ex) { exportCsv(ex.dataset.export, ex.dataset.file || 'export'); return; }
    const row = e.target.closest('tr[data-href]');
    if (row && !e.target.closest('a, button')) location.href = row.dataset.href;
  });

  function exportCsv(id, name) {
    const t = $(`#${id}`); if (!t) return;
    const cell = (c) => `"${c.textContent.replace(/\s+/g, ' ').trim().replace(/"/g, '""')}"`;
    const rows = $$('tr', t).filter((r) => !r.querySelector('.empty')).map((r) => $$('th,td', r).map(cell).join(','));
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([`\ufeff${rows.join('\r\n')}`], { type: 'text/csv;charset=utf-8' }));
    a.download = `${name}-${new Date().toISOString().slice(0, 10)}.csv`;
    a.click(); URL.revokeObjectURL(a.href);
    toast('Export downloaded.');
  }

  /* Bin Monitoring: oil added today, running total */
  const chart = $('#binChart');
  if (chart) {
    const s = data.series || [];
    if (!s.length) chart.innerHTML = '<p class="empty">No oil detected yet today.</p>';
    else {
      const W = 520; const H = 190; const pad = 28; const max = Math.max(...s.map((p) => p[1])) || 1;
      const x = (i) => pad + (s.length === 1 ? (W - 2 * pad) / 2 : (i * (W - 2 * pad)) / (s.length - 1));
      const y = (v) => H - pad - (v / max) * (H - 2 * pad);
      const pts = s.map((p, i) => `${x(i)},${y(p[1])}`).join(' ');
      chart.innerHTML = `<svg class="mini-chart" viewBox="0 0 ${W} ${H}" role="img" aria-label="Oil added today in kilograms">
        <line class="axis" x1="${pad}" y1="${H - pad}" x2="${W - pad}" y2="${H - pad}"/><text x="${pad}" y="14">kg</text><text x="${W - pad}" y="14" text-anchor="end">${num(max)} kg</text>
        <polyline class="area" points="${pad},${H - pad} ${pts} ${x(s.length - 1)},${H - pad}"/><polyline class="line" points="${pts}"/>
        ${s.map((p, i) => `<circle class="dot" cx="${x(i)}" cy="${y(p[1])}" r="4"><title>${esc(p[0])}: ${num(p[1])} kg</title></circle>`).join('')}
        <text x="${x(0)}" y="${H - 8}">${esc(s[0][0])}</text>${s.length > 1 ? `<text x="${x(s.length - 1)}" y="${H - 8}" text-anchor="end">${esc(s[s.length - 1][0])}</text>` : ''}</svg>`;
    }
  }
})();
