/* Admin Testing Records: Records, Batches, Configuration and Activity Log tabs.
 * Reads api/admin/testing_records.php (refreshed every few seconds), writes api/admin/testing_action.php. */
(() => {
  'use strict';
  const $ = (s, root = document) => root.querySelector(s);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const meta = (n) => ($(`meta[name="${n}"]`) || {}).content || '';
  const toast = (m) => window.BioLoop.toast(m);
  const API = '../api/admin/testing_records.php', ACT = '../api/admin/testing_action.php', FILE = '../api/admin/testing_file.php';

  const MONTHS = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  const parts = (d) => String(d || '').slice(0, 10).split('-');
  const DATE_FORMATS = {
    long: (d) => { const [y, m, day] = parts(d); return day ? `${MONTHS[m - 1]} ${+day}, ${y}` : ''; },
    num: (d) => { const [y, m, day] = parts(d); return day ? `${m}-${day}-${y}` : ''; },
  };
  const tableDate = (d) => { const [y, m, day] = parts(d); return `${day} ${MONTHS[m - 1].slice(0, 3).toUpperCase()} ${y}`; };
  const shortDate = (d) => { const [, m, day] = parts(d); return `${m}/${day}`; };
  const stamp = (d) => `${tableDate(d)} ${String(d).slice(11, 16)}`;

  const CLEAR = { pending: 'Pending', on_hold: 'On Hold', released: 'Released', rejected: 'Rejected' };
  const CATS = ['Feedstock', 'Biodiesel', 'Engine', 'Emissions'];
  const AREAS = { record: 'Records', batch: 'Batches', config: 'Configuration' };
  const ITEMS = [['Feedstock|', 'Feedstock'], ['Biodiesel|B100', 'Biodiesel'], ['Biodiesel|B5', 'Biodiesel B5'], ['Biodiesel|B10', 'Biodiesel B10'], ['Biodiesel|B20', 'Biodiesel B20'],
    ['Engine|B100', 'Engine'], ['Engine|B5', 'Engine B5'], ['Engine|B10', 'Engine B10'], ['Engine|B20', 'Engine B20'],
    ['Emissions|B100', 'Emissions'], ['Emissions|B5', 'Emissions B5'], ['Emissions|B10', 'Emissions B10'], ['Emissions|B20', 'Emissions B20']];

  const pill = (kind, text) => `<span class="pill ${kind}">${esc(text)}</span>`;
  const passPill = (s) => pill(s, s === 'pass' ? 'Pass' : 'Fail');
  const clearPill = (s) => pill(s, CLEAR[s]);
  const num = (v, dp) => (v === null || v === '' ? '&ndash;' : Number(v).toFixed(dp));
  const sym = (t) => (t === 'min' ? '≥' : '≤');

  /* ---------- Form building ---------- */
  const opts = (list, value) => list.map((o) => {
    const [v, label] = Array.isArray(o) ? o : [o, o];
    return `<option value="${esc(v)}"${String(v) === String(value) ? ' selected' : ''}>${esc(label)}</option>`;
  }).join('');
  const select = (name, list, value, extra = '') => `<select name="${name}" ${extra}>${opts(list, value)}</select>`;
  const input = (name, value, extra = '') => `<input name="${name}" value="${esc(value)}" autocomplete="off" ${extra}>`;
  const field = (label, control, required, cls = '') => `<label class="f ${cls}"><span>${label}${required ? ' <b class="req">*</b>' : ''}</span>${control}</label>`;
  const unitSelect = (name, value) => select(name, [...new Set([value, ...M.units].filter(Boolean))], value);
  const dateBox = (name, value, format, extra = '') => `<span class="datebox"><span class="dtext">${esc(DATE_FORMATS[format](value))}</span>
    <svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4M7 14h2M11 14h2M15 14h2M7 18h2M11 18h2"/></svg>
    <input type="date" name="${name}" value="${esc(value)}" max="${esc(M.today)}" data-format="${format}" required ${extra}></span>`;
  const addon = (...cells) => `<span class="addon">${cells.join('')}</span>`;
  const trashBtn = '<button type="button" class="trash" data-delete title="Delete" aria-label="Delete"><svg class="ic" viewBox="0 0 24 24"><path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/><path d="m10 11 4 5M14 11l-4 5"/></svg></button>';
  const reasonField = (what) => field('Reason for edit', `<textarea name="reason" rows="3" maxlength="255" placeholder="Explain why this ${what} is being changed..."></textarea>`, true);
  const foot = `<p class="err" data-err role="alert" hidden></p><div class="panel-foot"><button type="submit" class="btn primary grow">Save as new version</button>${trashBtn}</div>`;

  /* ---------- State ---------- */
  let M = null;                 // dropdown lists
  let tab = 'records';
  const state = {};             // per tab: filters, page, data, selected id
  let panelKey = '';            // which row (and version) the panel was built from
  let dirty = false;            // the person is typing in the panel: the live refresh leaves it alone
  let view = 'edit';            // 'edit' or 'history'

  async function get(params) {
    const res = await fetch(`${API}?${new URLSearchParams(params)}`, { cache: 'no-store', headers: { 'X-Live': '1' } });
    if (res.status === 401) { location.href = '../login.php?role=admin'; throw new Error('Signed out.'); }
    const out = await res.json().catch(() => null);
    if (!res.ok || !out) throw new Error((out && (out.detail ? `${out.error} (${out.detail})` : out.error)) || `The server answered with status ${res.status}.`);
    return out;
  }
  async function post(body) {
    const res = await fetch(ACT, { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': meta('csrf-token') }, body: JSON.stringify(body) });
    if (res.status === 401) { location.href = '../login.php?role=admin'; throw new Error('Signed out.'); }
    const out = await res.json().catch(() => null);
    if (!res.ok || !out) throw new Error((out && out.error) || `The server answered with status ${res.status}.`);
    return out;
  }

  /* ---------- What each tab shows ---------- */
  const DAYS = [['7', 'Last 7 Days'], ['30', 'Last 30 Days'], ['90', 'Last 90 Days'], ['365', 'Last 12 Months'], ['0', 'All Time']];
  const search = (label) => `<label class="f search"><span>${label}</span><span class="box-in"><input name="q" type="search" maxlength="40" autocomplete="off">
    <svg class="ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg></span></label>`;

  const TABS = {
    records: {
      noun: 'record', button: 'New Record', heads: ['Record', 'Batch', 'Tested Item', 'Parameter', 'Result', 'Status', 'Date', 'Remarks'],
      defaults: { q: '', days: '30', category: '', status: '' },
      filters: () => search('Batch ID') + field('Date Range', select('days', DAYS, '30'))
        + field('Category', select('category', [['', 'All Tests'], ...CATS.map((c) => [c, c])], ''))
        + field('Status', select('status', [['', 'All'], ['pass', 'Pass'], ['fail', 'Fail']], '')),
      row: (r) => `<td class="mono">${esc(r.code)}</td><td class="mono">${esc(r.batch)}</td><td>${esc(r.category)}${r.blend && r.blend !== 'B100' ? ' ' + esc(r.blend) : ''}</td>
        <td class="wrap">${esc(r.parameter)}</td><td class="mono">${esc(r.result)} ${esc(r.unit)}</td><td>${passPill(r.status)}</td><td class="mono strong">${shortDate(r.tested_at)}</td>
        <td><button type="button" class="link mono" data-remarks="${r.id}" title="Open remarks">${r.remarks.length}</button></td>`,
    },
    batches: {
      noun: 'batch', plural: 'batches', button: 'New Batch', heads: ['Batch', 'Source', 'Date Converted', 'Starting UCO', '% FFA', 'FAME Yield', 'Conversion', 'Status'],
      defaults: { q: '', days: '30', bin: '', status: '' },
      filters: () => search('Batch ID') + field('Date Range', select('days', DAYS, '30'))
        + field('Feedstock Source', select('bin', [['', 'All'], ...M.bins.map((b) => [b, b])], ''))
        + field('Clearance Status', select('status', [['', 'All'], ...Object.entries(CLEAR)], '')),
      row: (r) => `<td class="mono">${esc(r.code)}</td><td class="mono">${esc(r.source) || '&ndash;'}</td><td class="mono strong">${tableDate(r.date)}</td>
        <td class="mono">${num(r.starting_kg, 1)} kg</td><td class="mono strong">${num(r.ffa, 1)}</td><td class="mono">${r.biodiesel === null ? '&ndash;' : num(r.biodiesel, 1) + ' kg'}</td>
        <td class="mono">${r.conversion === null ? '&ndash;' : r.conversion + ' %'}</td><td>${clearPill(r.clearance)}</td>`,
    },
    config: {
      noun: 'limit', button: 'New Limit', heads: ['Parameter', 'Tested Item', 'Standard', 'Limit', 'Method', 'Required'],
      defaults: { q: '', standard: '', category: '' },
      filters: () => search('Parameter') + field('Standard', select('standard', [['', 'All'], ...M.standards.map((s) => [s, s])], ''))
        + field('Category', select('category', [['', 'All Tests'], ...CATS.map((c) => [c, c])], '')),
      row: (r) => `<td class="wrap">${esc(r.parameter)}</td><td>${esc(r.category)}</td><td class="mono">${esc(r.standard)}</td>
        <td class="mono strong">${sym(r.limit_type)} ${esc(r.limit)} ${esc(r.unit)}</td><td class="wrap">${esc(r.method)}</td><td>${r.required ? pill('pass', 'Required') : pill('muted', 'Optional')}</td>`,
    },
    activity: {
      noun: 'entry', plural: 'entries', button: '', heads: ['Date', 'User', 'Action', 'Area', 'Reference', 'Details'],
      defaults: { q: '', days: '30', area: '' },
      filters: () => search('Reference or User') + field('Date Range', select('days', DAYS, '30'))
        + field('Area', select('area', [['', 'All'], ...Object.entries(AREAS)], '')),
      row: (r) => `<td class="mono strong">${stamp(r.at)}</td><td>${esc(r.user)}</td><td>${pill({ Created: 'pass', Edited: 'pending', Deleted: 'fail', Moved: 'on_hold', Remarked: 'muted' }[r.action], r.action)}</td>
        <td>${AREAS[r.area]}</td><td class="mono wrap">${esc(r.ref)}</td><td class="wrap clip">${esc(r.detail)}</td>`,
    },
  };

  /* ---------- List ---------- */
  const painted = new WeakMap();
  function paint(el, html) { if (painted.get(el) !== html) { el.innerHTML = html; painted.set(el, html); } }
  const current = () => state[tab].data?.rows.find((r) => String(r.id) === String(state[tab].selected));

  function renderList() {
    const s = state[tab], d = s.data, t = TABS[tab];
    paint($('#rows'), d.rows.length
      ? d.rows.map((r) => `<tr data-id="${esc(r.id)}" tabindex="0" aria-selected="${String(r.id) === String(s.selected)}">${t.row(r)}</tr>`).join('')
      : `<tr class="empty"><td colspan="${t.heads.length}">Nothing matches these filters.${s.filters.days === '30' ? ' Try a wider date range.' : ''}</td></tr>`);
    const from = d.total ? (d.page - 1) * d.per_page + 1 : 0, plural = t.plural || `${t.noun}s`;
    $('#showing').textContent = d.total ? `Showing ${from} - ${Math.min(d.total, d.page * d.per_page)} of ${d.total} ${d.total === 1 ? t.noun : plural}` : `No ${plural}`;
    $('#prevBtn').hidden = d.page <= 1;
    $('#nextBtn').disabled = d.page >= d.pages;
  }

  function renderSummary(x) {
    if (!x) return;
    for (const [id, v] of [['#sumTotal', x.total], ['#sumPass', x.passed], ['#sumFail', x.failed], ['#sumPending', x.pending]]) $(id).textContent = v.toLocaleString('en-US');
  }
  function setLive(on) {
    $('#live').className = `live ${on ? 'on' : 'off'}`;
    $('#live').textContent = on ? 'Live' : 'Offline';
  }

  let seq = 0, timer;
  async function load() {
    clearTimeout(timer);
    const mine = ++seq, s = state[tab];
    try {
      const res = await get({ view: tab, page: s.page, ...s.filters });
      if (mine !== seq) return;
      // the records endpoint calls its list "records"
      s.data = { ...res, rows: res.rows || res.records };
      s.page = s.data.page;
      if (!current()) s.selected = s.data.rows[0]?.id ?? null;
      $('#banner').hidden = true;
      renderSummary(res.summary);
      setLive(true);
      renderList();
      await renderPanel();
    } catch (e) {
      if (mine !== seq) return;
      setLive(false);
      $('#banner').textContent = e.message === 'Failed to fetch' ? 'Could not reach the server.' : e.message;
      $('#banner').hidden = false;
    }
    if (!document.hidden) timer = setTimeout(load, Number(meta('refresh-ms')) || 3000);
  }
  async function refresh() {   // after a change: new dropdown lists, rebuilt panel, fresh rows
    M = await get({ view: 'meta' });
    panelKey = ''; dirty = false;
    await load();
  }

  /* ---------- Right-hand panel ---------- */
  const head = (code, badge, right = '') => `<div class="p-head"><h2 class="mono">${esc(code)}</h2>${badge}<span class="p-right">${right}</span></div>`;
  const tabsRow = (label) => `<div class="p-tabs" role="tablist"><button type="button" role="tab" data-view="edit" aria-selected="${view === 'edit'}">${label}</button>
    <button type="button" role="tab" data-view="history" aria-selected="${view === 'history'}">Version History</button></div>`;
  const changeList = (changes) => (changes.length ? `<ul class="changes">${changes.map((c) => `<li><span>${esc(c.field)}</span>${c.from ? `<del>${esc(c.from)}</del>` : ''}<ins>${esc(c.to || 'removed')}</ins></li>`).join('')}</ul>` : '');
  const historyList = (h) => (h.length ? h.map((e, i) => `<article class="ver"><header><b>Version ${h.length - i + 1}</b><time class="mono">${stamp(e.at)}</time></header>
      <p>${esc(e.by)} &middot; ${esc(e.reason)}</p>${changeList(e.changes)}</article>`).join('') : '<p class="muted pad">No changes yet. This is the first version.</p>');

  async function renderPanel() {
    const panel = $('#panel'), r = current();
    if (!r) { panelKey = ''; dirty = false; panel.innerHTML = `<p class="muted pad">Select a row to see its details.</p>`; return; }
    const key = [tab, r.id, r.version, view, tab === 'records' ? r.status : r.clearance].join('|');
    if (key === panelKey || (dirty && panelKey.startsWith(`${tab}|${r.id}|`))) return;   // never overwrite what is being typed
    const build = panelKey = key;
    dirty = false;

    if (tab === 'activity') {
      panel.innerHTML = head(r.ref, '') + `<div class="p-body"><dl class="facts">
        <dt>Action</dt><dd>${esc(r.action)}</dd><dt>Area</dt><dd>${AREAS[r.area]}</dd><dt>By</dt><dd>${esc(r.user)}</dd><dt>When</dt><dd class="mono">${stamp(r.at)}</dd>
        <dt>Details</dt><dd>${esc(r.detail)}</dd></dl>${r.changes.length ? '<h3>Changes</h3>' + changeList(r.changes) : ''}</div>`;
      return;
    }

    let history = null, batch = null;
    if (view === 'history') {
      const q = tab === 'records' ? { area: 'record', id: r.id } : tab === 'batches' ? { area: 'batch', id: r.id } : { area: 'config', id: r.parameter_id, code: `${r.standard} · ${r.parameter}` };
      history = (await get({ view: 'history', ...q })).history;
    } else if (tab === 'batches') {
      batch = await get({ view: 'batch', id: r.id });
    }
    if (panelKey !== build) return;   // something else was selected while waiting

    const body = history ? `<div class="p-body">${historyList(history)}</div>` : null;
    if (tab === 'records') {
      panel.innerHTML = head(r.code, passPill(r.status), `BATCH ID: <button type="button" class="link mono" data-goto="${esc(r.batch)}">${esc(r.batch)}</button>`) + tabsRow('Edit Record') + (body || `<form id="editForm" class="p-form">
        <div class="p-body">
          <div class="row c2">${field('Batch', select('batch_code', M.batches.map((b) => b.code), r.batch))}${field('Date', dateBox('date', r.tested_at.slice(0, 10), 'num'))}</div>
          ${field('Parameter', input('parameter', r.parameter, 'list="dlParams" maxlength="80" required') + paramList(r.category))}
          <div class="row c2">${field('Result', input('result', r.result, 'inputmode="decimal" required'))}${field('Unit', unitSelect('unit', r.unit))}</div>
          <div class="row c2">${field('Limit', `<span class="split">${select('limit_type', [['max', '≤'], ['min', '≥']], r.limit_type, 'aria-label="Limit direction"')}${input('limit', r.limit, 'inputmode="decimal" required aria-label="Limit value"')}</span>`)}${field('Unit', unitSelect('limit_unit', r.limit_unit))}</div>
          ${field('Method', input('method', r.method, 'maxlength="80" required'))}
          ${field('Standard', select('standard', [...new Set([r.standard, ...M.standards])], r.standard))}
          ${r.file ? `<p><a class="link" href="${FILE}?id=${r.id}">Download lab report</a></p>` : ''}
          ${reasonField('record')}
        </div>${foot}</form>`);
    } else if (tab === 'batches') {
      panel.innerHTML = head(r.code, clearPill(r.clearance)) + tabsRow('Edit Batch') + (body || batchForm(batch));
    } else {
      panel.innerHTML = head(r.parameter, r.required ? pill('pass', 'Required') : pill('muted', 'Optional'), esc(r.standard)) + tabsRow('Edit Limit') + (body || `<form id="editForm" class="p-form">
        <div class="p-body">
          <div class="row c2">${field('Tested Item', input('category', r.category, 'disabled'))}${field('Standard', input('standard', r.standard, 'disabled'))}</div>
          ${field('Parameter', input('parameter', r.parameter, 'disabled'))}
          <div class="row c2">${field('Limit', `<span class="split">${select('limit_type', [['max', '≤'], ['min', '≥']], r.limit_type, 'aria-label="Limit direction"')}${input('limit', r.limit, 'inputmode="decimal" required aria-label="Limit value"')}</span>`)}${field('Unit', input('unit', r.unit, 'list="dlUnits" maxlength="20" required') + list('dlUnits', M.units))}</div>
          ${field('Method', input('method', r.method, 'maxlength="80" required'))}
          <label class="check"><input type="checkbox" name="required" ${r.required ? 'checked' : ''}> Required test for every batch</label>
          ${reasonField('limit')}
        </div>${foot}</form>`);
    }
  }

  const list = (id, values) => `<datalist id="${id}">${values.map((v) => `<option value="${esc(v)}"></option>`).join('')}</datalist>`;
  const paramList = (category) => list('dlParams', M.parameters.filter((p) => p.category === category).map((p) => p.name));

  function batchForm(b) {
    // Source: the pickups the batch was made from. With one pickup it can be swapped for another with oil left.
    const single = b.sources.length === 1;
    const sourceList = single
      ? [[b.sources[0].pickup_id, b.sources[0].bin_code], ...M.pickups.filter((p) => p.id !== b.sources[0].pickup_id).map((p) => [p.id, `${p.bin} · ${p.code}`])]
      : [['', b.source || '–']];
    const reagents = (kind) => M.reagents.filter((g) => g.kind === kind).map((g) => g.name);
    const dosing = (x) => `<div class="row c2">
      ${field('Catalyst', addon(input(`${x}_catalyst_amt`, b[`${x}_catalyst_amt`], 'inputmode="decimal" aria-label="Catalyst amount"'), '<i>g</i>', select(`${x}_catalyst`, reagents('catalyst'), b[`${x}_catalyst`], 'aria-label="Catalyst"')))}
      ${field('Alcohol', addon(input(`${x}_alcohol_amt`, b[`${x}_alcohol_amt`], 'inputmode="decimal" aria-label="Alcohol amount"'), '<i>L</i>', select(`${x}_alcohol`, reagents('alcohol'), b[`${x}_alcohol`], 'aria-label="Alcohol"')))}</div>`;
    const n = (name, value) => input(name, value ?? '', 'inputmode="decimal"');
    return `<form id="editForm" class="p-form">
      <div class="p-body scroll">
        <h3>Feedstock Profile</h3>
        <div class="row c2">${field('Source', select('pickup_id', sourceList, sourceList[0][0], single ? '' : 'disabled'))}${field('Date Converted', dateBox('date', b.date, 'long'))}</div>
        <div class="row c3">${field('Starting UCO (kg)', input('starting_kg', b.starting_kg.toFixed(1), `inputmode="decimal" ${single ? '' : 'readonly'}`))}${field('Initial FFA (%)', n('ffa', b.ffa))}${field('Moisture (%)', n('moisture', b.moisture))}</div>
        ${field('Appearance', input('appearance', b.appearance, 'maxlength="80"'))}
        <h3>Stage 1 - Esterification</h3>
        ${dosing('e')}
        <div class="row c2">${field('Resulting FFA (%)', n('e_ffa', b.e_ffa))}</div>
        <h3>Stage 2 - Transesterification</h3>
        ${dosing('t')}
        <div class="row c3">${field('Temperature (°C)', n('t_temp', b.t_temp))}${field('Time', addon(n('t_time', b.t_time), '<i>min</i>'))}${field('Molar Ratio', input('t_ratio', b.t_ratio ? `${b.t_ratio} : 1` : '', 'placeholder="6 : 1"'))}</div>
        <div class="row c2">${field('Agitation', addon(n('t_agit', b.t_agit), '<i>RPM</i>'))}${field('Settling', addon(n('t_settle', b.t_settle), '<i>h</i>'))}</div>
        <h3>Output</h3>
        <div class="row c2">${field('Biodiesel (kg)', n('biodiesel', b.biodiesel))}${field('Glycerol (kg)', n('glycerol', b.glycerol))}</div>
        <p class="hint" id="convHint">${conversionText(b.starting_kg, b.biodiesel)}</p>
        <h3>Clearance</h3>
        ${field('Clearance Status', select('clearance', Object.entries(CLEAR), b.clearance))}
        ${reasonField('batch')}
      </div>${foot}</form>`;
  }
  const conversionText = (kg, out) => (Number(kg) > 0 && out !== null && out !== ''
    ? `FAME conversion: ${Math.round((Number(out) / Number(kg)) * 100)}%, calculated from starting UCO and biodiesel yield`
    : 'FAME conversion is calculated from starting UCO and biodiesel yield');

  /* ---------- Save and delete from the panel ---------- */
  const ACTIONS = { records: 'record', batches: 'batch', config: 'config' };
  const formData = (form) => Object.fromEntries(new FormData(form));
  const showErr = (root, message) => { const e = $('[data-err]', root); e.textContent = message; e.hidden = !message; };

  async function send(form, body) {
    showErr(form, '');
    const buttons = form.querySelectorAll('button'); buttons.forEach((b) => { b.disabled = true; });
    try { toast((await post(body)).message); await refresh(); }
    catch (e) { showErr(form, e.message); }
    finally { buttons.forEach((b) => { b.disabled = false; }); }
  }

  $('#panel').addEventListener('input', (e) => {
    const form = e.target.closest('form');
    if (!form) return;
    dirty = true;
    if (tab === 'batches') $('#convHint').textContent = conversionText(form.elements.starting_kg.value, form.elements.biodiesel.value);
  });
  $('#panel').addEventListener('submit', (e) => {
    e.preventDefault();
    const r = current();
    send(e.target, { ...formData(e.target), action: `${ACTIONS[tab]}_update`, id: r.id, version: r.version });
  });
  $('#panel').addEventListener('click', (e) => {
    const v = e.target.closest('[data-view]'), del = e.target.closest('[data-delete]'), go = e.target.closest('[data-goto]');
    if (v) { view = v.dataset.view; panelKey = ''; dirty = false; renderPanel(); }
    if (go) { state.batches = { filters: { ...TABS.batches.defaults, q: go.dataset.goto, days: '0' }, page: 1, selected: null }; openTab('batches'); }
    if (del) {
      const form = del.closest('form'), reason = form.elements.reason.value.trim(), r = current();
      if (!reason) { showErr(form, 'Give a reason for deleting this first.'); form.elements.reason.focus(); return; }
      confirmBox(`Delete ${tab === 'config' ? `${r.standard} · ${r.parameter}` : r.code}?`, 'This cannot be undone. The reason is kept in the Activity Log.',
        () => send(form, { action: `${ACTIONS[tab]}_delete`, id: r.id, reason }));
    }
  });
  // the date boxes show a formatted date over a native date input
  document.addEventListener('click', (e) => { const i = e.target.closest('.datebox input'); try { i?.showPicker(); } catch { /* typed input still works */ } });
  document.addEventListener('input', (e) => {
    const i = e.target.closest('.datebox input');
    if (i) i.parentElement.querySelector('.dtext').textContent = DATE_FORMATS[i.dataset.format](i.value);
  });

  /* ---------- Windows ---------- */
  const dlg = $('#dlg');
  const x = '<button type="button" class="x" data-close aria-label="Close">&times;</button>';
  function openDialog(html, cls = '') { dlg.className = cls; dlg.innerHTML = html; dlg.showModal(); }
  dlg.addEventListener('click', (e) => { if (e.target.closest('[data-close]')) dlg.close(); });
  const dlgFoot = (label) => `<p class="err" data-err role="alert" hidden></p><div class="dlg-foot"><button type="button" class="btn" data-close>Cancel</button><button type="submit" class="btn primary">${label}</button></div>`;

  function confirmBox(title, text, yes) {
    openDialog(`<form><header><h2 id="dlgTitle">${esc(title)}</h2>${x}</header><p>${esc(text)}</p>${dlgFoot('Delete')}</form>`, 'small');
    $('form', dlg).onsubmit = (e) => { e.preventDefault(); dlg.close(); yes(); };
  }

  async function submitDialog(form, work) {
    showErr(form, '');
    const b = $('[type="submit"]', form); b.disabled = true;
    try { await work(); dlg.close(); await refresh(); }
    catch (e) { showErr(form, e.message); b.disabled = false; }
  }

  function newRecord() {
    if (!M.batches.length) return toast('Create a batch first.');
    let override = false;
    openDialog(`<form><header><span class="flask"><svg class="ic"><use href="#i-flask"/></svg></span><h2 id="dlgTitle">New Test Record</h2>${x}</header>
      <div class="row c2">${field('Batch', select('batch_code', M.batches.map((b) => b.code), M.batches[0].code), true)}${field('Date Tested', dateBox('date', M.today, 'long'), true)}</div>
      <div class="strip mono" id="strip"></div>
      <h3>Test</h3>
      <div class="row c2">${field('Tested Item', select('tested_item', ITEMS, 'Biodiesel|B100'), true)}${field('Parameter', '<select name="parameter" required></select>', true)}</div>
      <div class="row c2">
        <div>${field('Result', `<span class="join">${input('result', '', 'inputmode="decimal" required')}<select name="unit" aria-label="Result unit"></select></span>`, true)}<p class="verdict" id="verdict"></p></div>
        <div><span class="f"><span>Limit</span><span id="limitRead"><input id="limitText" readonly aria-label="Limit"></span>
          <span class="split3" id="limitEdit" hidden>${select('limit_type', [['max', '≤'], ['min', '≥']], 'max', 'aria-label="Limit direction"')}${input('limit', '', 'inputmode="decimal" aria-label="Limit value"')}<select name="limit_unit" aria-label="Limit unit"></select></span></span>
          <button type="button" class="link green" id="override">Override limit</button></div></div>
      <div class="row c2">${field('Method', input('method', '', 'maxlength="80" required'), true)}${field('Standard', '<select name="standard" required></select>', true)}</div>
      <h3>Details</h3>
      <div class="row c2">${field('Tested By', input('tested_by', '', 'list="dlTesters" maxlength="80" required') + list('dlTesters', M.testers), true)}${field('Lab report or printout (optional)', '<input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png">')}</div>
      ${field('Remarks', '<textarea name="remarks" rows="2" maxlength="1000" placeholder="Optional"></textarea>')}
      ${dlgFoot('Save Record')}</form>`);
    const form = $('form', dlg), el = form.elements;
    const category = () => el.tested_item.value.split('|')[0];
    const found = () => M.limits.filter((l) => l.category === category() && l.parameter === el.parameter.value);
    const units = (v) => opts([...new Set([v, ...M.units].filter(Boolean))], v);

    const strip = () => {
      const b = M.batches.find((y) => y.code === el.batch_code.value);
      $('#strip', form).innerHTML = `<span>Source: <b>${esc(b.source || '–')}</b></span><span>Starting UCO: <b>${b.starting_kg.toFixed(1)} kg</b></span><span>Clearance: ${clearPill(b.clearance)}</span>`;
    };
    const verdict = () => {
      const res = el.result.value, lim = el.limit.value, v = $('#verdict', form);
      if (res === '' || lim === '' || Number.isNaN(Number(res))) { v.textContent = ''; return; }
      const pass = el.limit_type.value === 'max' ? Number(res) <= Number(lim) : Number(res) >= Number(lim);
      v.textContent = `${pass ? 'Pass' : 'Fail'} (Calculated automatically)`;
      v.className = `verdict ${pass ? 'ok' : 'bad'}`;
    };
    const standardChosen = () => {
      const l = found().find((y) => y.standard === el.standard.value);
      if (l) {
        el.limit_type.value = l.limit_type; el.limit.value = l.limit; el.limit_unit.innerHTML = units(l.unit);
        el.unit.innerHTML = units(l.unit); el.method.value = l.method;
      }
      $('#limitText', form).value = l ? `${sym(l.limit_type)} ${l.limit} ${l.unit}` : '';
      if (!l && !override) toggle(true);
      verdict();
    };
    const parameterChosen = () => {
      const std = found().map((l) => l.standard);
      el.standard.innerHTML = opts(std.length ? std : M.standards, std[0]);
      standardChosen();
    };
    const itemChosen = () => {
      const names = M.parameters.filter((p) => p.category === category() && M.limits.some((l) => l.category === p.category && l.parameter === p.name)).map((p) => p.name);
      el.parameter.innerHTML = names.length ? opts(names) : '<option value="">Add one in Configuration</option>';
      el.unit.innerHTML = units(''); el.limit.value = ''; el.method.value = '';
      parameterChosen();
    };
    function toggle(on) {
      override = on;
      $('#limitEdit', form).hidden = !on; $('#limitRead', form).hidden = on;
      if (on && !el.limit_unit.options.length) el.limit_unit.innerHTML = units(el.unit.value);
      $('#override', form).textContent = on ? 'Use standard limit' : 'Override limit';
    }
    $('#override', form).onclick = () => { toggle(!override); if (!override) standardChosen(); };
    form.addEventListener('input', verdict);
    el.batch_code.onchange = strip; el.tested_item.onchange = itemChosen; el.parameter.onchange = parameterChosen; el.standard.onchange = standardChosen;
    strip(); itemChosen();

    form.onsubmit = (e) => {
      e.preventDefault();
      const data = formData(form), file = el.file.files[0];
      const [cat, blend] = data.tested_item.split('|');
      delete data.file; delete data.tested_item;
      submitDialog(form, async () => {
        if (file && file.size > 5 * 1024 * 1024) throw new Error('The lab report can be up to 5 MB.');
        const out = await post({ ...data, category: cat, blend, action: 'record_new' });
        let message = out.message;
        if (file) {
          const fd = new FormData(); fd.append('id', out.id); fd.append('file', file);
          const res = await fetch(FILE, { method: 'POST', headers: { 'X-CSRF-Token': meta('csrf-token') }, body: fd });
          if (!res.ok) message += ' The lab report was not attached: ' + ((await res.json().catch(() => ({}))).error || 'upload failed.');
        }
        state.records.selected = out.id; state.records.page = 1;
        toast(message);
      });
    };
  }

  function newBatch() {
    const first = M.pickups[0];
    openDialog(`<form><header><h2 id="dlgTitle">New Batch</h2>${x}</header>
      <div class="row c2">${field('Batch ID', input('batch_id', M.next_batch, 'disabled'))}${field('Date Converted', dateBox('date', M.today, 'long'), true)}</div>
      <div class="row c2">${field('Linked Pickup Task', M.pickups.length ? select('pickup_id', M.pickups.map((p) => [p.id, p.code]), first.id, 'required') : '<select name="pickup_id" disabled><option>No pickup with oil left</option></select>', true)}
        ${field('Starting UCO (kg)', input('starting_kg', first ? first.kg.toFixed(1) : '', 'inputmode="decimal" required'), true)}</div>
      <p class="hint" id="pickHint"></p>
      ${dlgFoot('Create Batch')}</form>`, 'mid');
    const form = $('form', dlg), el = form.elements;
    const hint = () => {
      const p = M.pickups.find((y) => String(y.id) === el.pickup_id.value);
      $('#pickHint', form).textContent = p ? `${p.bin}: ${p.kg.toFixed(1)} kg left from this pickup.` : 'Log a collected pickup first.';
      return p;
    };
    el.pickup_id.onchange = () => { const p = hint(); if (p) el.starting_kg.value = p.kg.toFixed(1); };
    hint();
    $('[type="submit"]', form).disabled = !first;
    form.onsubmit = (e) => {
      e.preventDefault();
      submitDialog(form, async () => {
        toast((await post({ ...formData(form), action: 'batch_new' })).message);
        state.batches.selected = null; state.batches.page = 1;
      });
    };
  }

  function newLimit() {
    openDialog(`<form><header><h2 id="dlgTitle">New Limit</h2>${x}</header>
      <div class="row c2">${field('Tested Item', select('category', CATS, 'Biodiesel'), true)}${field('Parameter', input('parameter', '', 'list="dlNewParams" maxlength="80" required') + '<datalist id="dlNewParams"></datalist>', true)}</div>
      <div class="row c2">${field('Standard', input('standard', '', 'list="dlStd" maxlength="40" required placeholder="Pick or type a new one"') + list('dlStd', M.standards), true)}
        ${field('Limit', `<span class="split">${select('limit_type', [['max', '≤'], ['min', '≥']], 'max', 'aria-label="Limit direction"')}${input('limit', '', 'inputmode="decimal" required aria-label="Limit value"')}</span>`, true)}</div>
      <div class="row c2">${field('Unit', input('unit', '', 'list="dlUnits2" maxlength="20" required') + list('dlUnits2', M.units), true)}${field('Method', input('method', '', 'maxlength="80" required'), true)}</div>
      <label class="check"><input type="checkbox" name="required"> Required test for every batch</label>
      ${dlgFoot('Save Limit')}</form>`);
    const form = $('form', dlg), el = form.elements;
    const names = () => { $('#dlNewParams', form).innerHTML = M.parameters.filter((p) => p.category === el.category.value).map((p) => `<option value="${esc(p.name)}"></option>`).join(''); };
    el.category.onchange = names; names();
    form.onsubmit = (e) => {
      e.preventDefault();
      submitDialog(form, async () => { toast((await post({ ...formData(form), action: 'config_new' })).message); });
    };
  }

  function remarks(id) {
    const r = state.records.data.rows.find((y) => y.id === id);
    if (!r) return;
    openDialog(`<form><header><h2 id="dlgTitle">Remarks on ${esc(r.code)}</h2>${x}</header>
      <ul class="thread">${r.remarks.map((m) => `<li><p><b>${esc(m.mine ? 'You' : m.author)}</b> <time class="mono">${stamp(m.at)}</time></p><p>${esc(m.body)}</p></li>`).join('') || '<li class="muted">No remarks yet.</li>'}</ul>
      ${field('Add a remark', '<textarea name="body" rows="3" maxlength="1000" required></textarea>')}${dlgFoot('Post')}</form>`, 'mid');
    const form = $('form', dlg);
    form.onsubmit = (e) => {
      e.preventDefault();
      submitDialog(form, async () => { toast((await post({ action: 'remark', id, body: form.elements.body.value })).message); });
    };
  }

  /* ---------- Export: every page of the current filters as CSV ---------- */
  const EXPORT = {
    records: [['Record', 'code'], ['Batch', 'batch'], ['Tested Item', 'category'], ['Parameter', 'parameter'], ['Result', 'result'], ['Unit', 'unit'], ['Limit', 'limit'], ['Status', 'status'], ['Standard', 'standard'], ['Method', 'method'], ['Tested By', 'tested_by'], ['Date', 'tested_at']],
    batches: [['Batch', 'code'], ['Source', 'source'], ['Date Converted', 'date'], ['Starting UCO (kg)', 'starting_kg'], ['FFA %', 'ffa'], ['FAME Yield (kg)', 'biodiesel'], ['Conversion %', 'conversion'], ['Status', 'clearance']],
    config: [['Parameter', 'parameter'], ['Tested Item', 'category'], ['Standard', 'standard'], ['Direction', 'limit_type'], ['Limit', 'limit'], ['Unit', 'unit'], ['Method', 'method'], ['Required', 'required']],
    activity: [['Date', 'at'], ['User', 'user'], ['Action', 'action'], ['Area', 'area'], ['Reference', 'ref'], ['Details', 'detail']],
  };
  $('#exportBtn').addEventListener('click', async () => {
    const t = tab, rows = [EXPORT[t].map((c) => c[0])];
    try {
      for (let page = 1, pages = 1; page <= pages; page++) {
        const d = await get({ view: t, ...state[t].filters, page });
        pages = d.pages;
        (d.rows || d.records).forEach((r) => rows.push(EXPORT[t].map((c) => r[c[1]])));
      }
    } catch (e) { return toast(e.message); }
    // A leading = + - @ would be run as a formula by a spreadsheet.
    const cell = (v) => `"${String(v ?? '').replace(/^([=+@\t\r]|-(?!\d))/, "'$1").replace(/"/g, '""')}"`;
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['\ufeff' + rows.map((r) => r.map(cell).join(',')).join('\r\n')], { type: 'text/csv' }));
    a.download = `testing-${t}.csv`;
    a.click();
    URL.revokeObjectURL(a.href);
  });

  /* ---------- Tabs, filters, paging, rows ---------- */
  function openTab(name) {
    tab = name;
    const t = TABS[tab];
    state[tab] ||= { filters: { ...t.defaults }, page: 1, selected: null };
    view = 'edit'; panelKey = ''; dirty = false;
    document.querySelectorAll('[data-tab]').forEach((b) => b.setAttribute('aria-selected', b.dataset.tab === tab));
    history.replaceState(null, '', `#${tab}`);
    $('#grid').dataset.tab = tab;
    $('#newBtn').hidden = !t.button;
    $('#newLabel').textContent = t.button;
    $('#filters').innerHTML = t.filters();
    Object.entries(state[tab].filters).forEach(([k, v]) => { $('#filters').elements[k].value = v; });
    $('#thead').innerHTML = `<tr>${t.heads.map((h) => `<th>${h}</th>`).join('')}</tr>`;
    paint($('#rows'), `<tr class="empty"><td colspan="${t.heads.length}">Loading...</td></tr>`);
    $('#panel').innerHTML = '';
    load();
  }
  document.querySelectorAll('[data-tab]').forEach((b) => b.addEventListener('click', () => M && openTab(b.dataset.tab)));
  $('#newBtn').addEventListener('click', () => M && ({ records: newRecord, batches: newBatch, config: newLimit }[tab])?.());

  let typing;
  $('#filters').addEventListener('input', (e) => {
    state[tab].filters[e.target.name] = e.target.value.trim();
    state[tab].page = 1; dirty = false; panelKey = '';
    clearTimeout(typing); typing = setTimeout(load, e.target.name === 'q' ? 250 : 0);
  });
  $('#prevBtn').addEventListener('click', () => { state[tab].page -= 1; dirty = false; load(); });
  $('#nextBtn').addEventListener('click', () => { state[tab].page += 1; dirty = false; load(); });

  function choose(tr) {
    if (!tr?.dataset.id) return;
    state[tab].selected = tr.dataset.id;
    view = 'edit'; dirty = false; panelKey = '';
    renderList(); renderPanel();
    $(`#rows tr[data-id="${CSS.escape(tr.dataset.id)}"]`)?.focus({ preventScroll: true });
    if (matchMedia('(max-width: 1100px)').matches) $('#panel').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
  $('#rows').addEventListener('click', (e) => {
    const rem = e.target.closest('[data-remarks]');
    if (rem) return remarks(Number(rem.dataset.remarks));
    choose(e.target.closest('tr'));
  });
  $('#rows').addEventListener('keydown', (e) => {
    if ((e.key === 'Enter' || e.key === ' ') && e.target.matches('tr')) { e.preventDefault(); choose(e.target); }
  });
  document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else if (M) load(); });

  get({ view: 'meta' }).then((m) => {
    M = m;
    const wanted = location.hash.slice(1);
    openTab(TABS[wanted] ? wanted : 'records');
  }).catch((e) => { $('#banner').textContent = e.message; $('#banner').hidden = false; });
})();
