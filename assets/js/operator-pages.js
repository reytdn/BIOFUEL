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
      form('Record a collection', `<label>BIN<select name="bin_code">${bins.map((b) => opt(b.code, `${b.code} • ${b.location}`, b.code === pre)).join('')}</select></label>
        <label>COLLECTED WEIGHT (KG)<input name="weight_kg" type="number" step="0.1" min="0.1" required></label>
        <label>NOTE<input name="note" type="text" maxlength="255" placeholder="Optional note"></label>
        <p class="hint">Filled in from the bin's reading. Change it if you weighed the oil. The bin resets to empty.</p>`, 'Log pickup',
        (v) => act({ action: 'pickup', ...v }));
      const sel = $('select[name=bin_code]'); const w = $('input[name=weight_kg]');
      const fill = () => { const b = bins.find((x) => x.code === sel.value); w.value = b ? b.weight_kg.toFixed(1) : ''; };
      sel.addEventListener('change', fill); fill();
    },
    'bin-status'(el) { busy(el, () => act({ action: 'bin_status', bin_code: el.dataset.bin, status: el.dataset.status })); },
    'batch-new'() {
      const bins = data.bin_options || [];
      const list = bins.map((b) => `<label class="check"><input type="checkbox" name="bins" value="${esc(b.bin_code)}"><span class="grow"><b>${esc(b.bin_code)}</b> • ${esc(b.location_name)}</span><b>${num(b.liters)} L</b></label>`).join('');
      form('Create a batch', `<label>FEEDSTOCK<input value="Used cooking oil (UCO)" disabled></label>
        ${list ? `<span class="label">SOURCE BINS</span>${list}<p class="hint">The batch takes the oil collected from the bins you tick.</p>` : '<p class="hint">No collected oil is waiting. Log a pickup first, or type the volume.</p>'}
        <label>VOLUME (L)<input name="liters" type="number" step="0.1" min="1" ${list ? '' : 'required'} placeholder="${list ? 'Only if no bin is ticked' : 'Liters'}"></label>`, 'Create batch', (v) => {
        const bins = $$('input[name=bins]:checked').map((i) => i.value);
        if (!bins.length && !v.liters) throw new Error('Tick a source bin or enter the volume.');
        return act({ action: 'batch_new', bins, liters: bins.length ? '' : v.liters });
      });
    },
    'batch-advance'(el) { busy(el, () => act({ action: 'batch_advance', id: Number(el.dataset.id), stage: Number(el.dataset.stage) })); },
    'test-new'(el) {
      const batches = data.batches || [];
      const code = el.dataset.batch || ''; const stage0 = el.dataset.stage || 'feedstock';
      if (!batches.length && !code) return toast('Create a batch first.');
      const list = code && !batches.find((b) => b.code === code) ? [{ code }, ...batches] : batches;
      form('Link a result to a batch', `<label>BATCH<select name="batch_code">${list.map((b) => opt(b.code, b.code, b.code === code)).join('')}</select></label>
        <label>TEST STAGE<select name="stage">${opt('feedstock', 'Feedstock', stage0 === 'feedstock')}${opt('b100', 'B100 quality', stage0 === 'b100')}${opt('blend', 'Blend check', stage0 === 'blend')}</select></label>
        <div data-stage="feedstock" class="field-grid"><label>FFA (%)<input name="ffa" type="number" step="0.01" min="0" max="100"></label><label>WATER (%)<input name="water" type="number" step="0.001" min="0" max="100"></label>
          <label class="full">VISUAL CHECK<select name="visual">${opt('clear', 'Clear')}${opt('cloudy', 'Cloudy')}${opt('dark', 'Dark')}</select></label></div>
        <div data-stage="b100" class="field-grid" hidden><label>VISCOSITY (mm²/s)<input name="viscosity" type="number" step="0.01" min="0"></label><label>FLASH POINT (°C)<input name="flash_point" type="number" step="0.1" min="0"></label></div>
        <div data-stage="blend" class="field-grid" hidden><label>TARGET<select name="blend_target">${opt('20', 'B20')}${opt('33', 'B33', true)}${opt('50', 'B50')}</select></label><label>MEASURED RATIO (%)<input name="blend_ratio" type="number" step="0.01" min="0" max="100"></label></div>
        <label>NOTES<input name="notes" type="text" maxlength="255" placeholder="Optional notes"></label>`, 'Save and link to batch',
        (v) => act({ action: 'test_save', ...v }), true);
      const sel = $('select[name=stage]');
      const sync = () => $$('[data-stage]', $('#dialog')).forEach((d) => { if (d.tagName !== 'BUTTON') d.hidden = d.dataset.stage !== sel.value; });
      sel.addEventListener('change', sync); sync();
    },
    'test-review'(el) { busy(el, () => act({ action: 'test_review', id: Number(el.dataset.id) })); },
    'order-new'(el) {
      const bins = data.bins || []; const rel = data.released || [];
      const code = el.dataset.batch || '';
      form('Create delivery order', `<div class="seg-radio"><label><input type="radio" name="type" value="inbound" ${code ? '' : 'checked'}>Inbound</label><label><input type="radio" name="type" value="outbound" ${code ? 'checked' : ''}>Outbound</label></div>
        <span class="label" id="refLabel">BINS</span><div id="refList"></div>
        <p class="hint" id="refHint"></p>
        <label>DESTINATION<select name="destination"></select></label>
        <label>DATE<input name="date" type="date" min="${esc(data.today)}" value="${esc(data.today)}" required></label>`, 'Create order', (v) => {
        const references = $$('input[name=reference]:checked').map((i) => i.value);
        if (!references.length) throw new Error(type() === 'inbound' ? 'Tick at least one bin.' : 'Tick at least one released batch.');
        return act({ action: 'delivery_new', type: type(), references, destination: v.destination, date: v.date });
      });
      const type = () => $('input[name=type]:checked').value;
      const sync = () => {
        const inb = type() === 'inbound';
        $('#refLabel').textContent = inb ? 'BINS TO COLLECT' : 'RELEASED BATCHES';
        $('#refList').innerHTML = inb
          ? bins.map((b) => `<label class="check"><input type="checkbox" name="reference" value="${esc(b.code)}"><span class="grow"><b>${esc(b.code)}</b> • ${esc(b.location)}</span></label>`).join('')
          : (rel.map((b) => `<label class="check"><input type="checkbox" name="reference" value="${esc(b.code)}" ${b.code === code ? 'checked' : ''}><span class="grow"><b>${esc(b.code)}</b></span><b>${num(b.liters)} L</b></label>`).join('') || '<p class="empty">No released batch yet.</p>');
        $('#refHint').textContent = inb ? 'One order can collect from several bins. The litres come from each bin\'s latest pickup.' : 'One order can deliver several released batches to the same recipient.';
        $('select[name=destination]').innerHTML = inb ? opt(data.hub, data.hub) : (data.recipients || []).map((r) => opt(r, r)).join('');
        $('select[name=destination]').disabled = inb;
      };
      $$('input[name=type]').forEach((r) => r.addEventListener('change', sync)); sync();
    },
    'order-advance'(el) { busy(el, () => act({ action: 'delivery_advance', id: Number(el.dataset.id), status: el.dataset.status })); },
    read(el) { busy(el, () => act({ action: 'notifications_read', id: Number(el.dataset.id) })); },
    'read-all'(el) { busy(el, () => act({ action: 'notifications_read' })); },
  };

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
