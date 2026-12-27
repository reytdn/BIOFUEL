/* Admin testing records: new record, edit/delete with version history, export. The list comes from adviser-testing.js. */
(() => {
  'use strict';
  const $ = (s) => document.querySelector(s);
  const dialog = $('#newDialog'), form = $('#newForm'), edit = $('#editForm');
  const COLS = { category: 'test_category', blend: 'biodiesel_blend', parameter: 'test_parameter', result: 'test_result', unit: 'test_unit', limit: 'test_limit', method: 'test_method', standard: 'test_standard' };

  // The edit panel reuses the fields of the "new record" window, so the two never drift apart.
  form.querySelectorAll('label').forEach((label) => {
    const copy = label.cloneNode(true), field = copy.querySelector('[name]');
    field.name = COLS[field.name] || field.name;
    $('#editFields').append(copy);
  });
  $('#editFields').insertAdjacentHTML('beforeend', `<label>Limit unit<input class="input" name="limit_unit" required maxlength="20"></label>
    <label>Date<input class="input" type="date" name="date" required></label>
    <label class="full">Reason for edit or delete<textarea name="reason" rows="2" maxlength="255" required></textarea></label>`);

  async function send(body) {
    const res = await fetch('../api/admin/testing_action.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': $('meta[name="csrf-token"]').content },
      body: JSON.stringify(body),
    });
    const out = await res.json().catch(() => null);
    if (!res.ok || !out) throw new Error((out && out.error) || `The server answered with status ${res.status}.`);
    return out;
  }
  async function run(body, errorBox) {
    errorBox.hidden = true;
    try { await send(body); location.reload(); }
    catch (ex) { errorBox.textContent = ex.message; errorBox.hidden = false; }
  }

  let current = null;
  document.addEventListener('record:shown', async ({ detail: r }) => {
    edit.hidden = !r;
    if (!r) { current = null; return; }
    if (current === r.id) return;   // keep what is being typed during the live refresh
    current = r.id;
    const values = { batch_code: r.batch, test_category: r.category, biodiesel_blend: r.blend || 'B100', test_parameter: r.parameter, test_result: r.result, test_unit: r.unit,
      test_limit: r.limit, limit_unit: r.limit_unit, limit_type: r.limit_type, test_method: r.method, test_standard: r.standard, date: r.tested_at.slice(0, 10), reason: '' };
    Object.entries(values).forEach(([k, v]) => { edit.elements[k].value = v; });
    $('#editTitle').textContent = `${r.code} (${r.status === 'pass' ? 'Pass' : 'Fail'})`;
    $('#editErr').hidden = true;
    const list = $('#history ul');
    list.replaceChildren();
    const { history } = await send({ action: 'history', test_id: r.id }).catch(() => ({ history: [] }));
    if (current !== r.id) return;
    (history.length ? history : [null]).forEach((h) => {
      const li = document.createElement('li');
      if (h) { const old = JSON.parse(h.snapshot); li.textContent = `${h.changed_at}: ${h.reason} (was ${old.test_parameter} ${Number(old.test_result)} ${old.test_unit})`; }
      else li.textContent = 'No earlier versions.';
      list.append(li);
    });
  });

  edit.addEventListener('submit', (e) => { e.preventDefault(); run({ ...Object.fromEntries(new FormData(edit)), action: 'test_update', test_id: current }, $('#editErr')); });
  $('#delBtn').addEventListener('click', (e) => {
    const b = e.target;
    if (b.textContent === 'Delete') { b.textContent = 'Click again to delete'; setTimeout(() => { b.textContent = 'Delete'; }, 4000); return; }
    run({ action: 'test_delete', test_id: current, reason: edit.elements.reason.value }, $('#editErr'));
  });

  $('#newBtn').addEventListener('click', () => { $('#newErr').hidden = true; dialog.showModal(); });
  $('#newCancel').addEventListener('click', () => dialog.close());
  form.addEventListener('submit', (e) => {
    e.preventDefault();
    const f = Object.fromEntries(new FormData(form));
    run({ ...f, action: 'test_save', limit_unit: f.unit }, $('#newErr'));
  });

  $('#exportBtn').addEventListener('click', async () => {
    const qs = new URLSearchParams({ q: $('#fQ').value.trim(), days: $('#fDays').value, category: $('#fCat').value, status: $('#fStatus').value });
    const rows = [['Record', 'Batch', 'Category', 'Parameter', 'Result', 'Unit', 'Status', 'Date']];
    for (let page = 1, pages = 1; page <= pages; page++) {
      qs.set('page', page);
      const d = await (await fetch(`../api/admin/testing_records.php?${qs}`)).json();
      pages = d.pages;
      d.records.forEach((r) => rows.push([r.code, r.batch, r.category, r.parameter, r.result, r.unit, r.status, r.tested_at]));
    }
    // A leading = + - @ would be run as a formula by a spreadsheet.
    const cell = (v) => `"${String(v ?? '').replace(/^([=+@]|-(?!\d))/, "'$1").replace(/"/g, '""')}"`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + rows.map((r) => r.map(cell).join(',')).join('\r\n')], { type: 'text/csv' }));
    a.download = 'testing-records.csv';
    a.click();
  });
})();
