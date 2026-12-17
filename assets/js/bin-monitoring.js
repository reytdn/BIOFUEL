/* BioLoop - Bin Monitoring page logic */
(() => {
  'use strict';

  /* ================= Settings ================= */
  const API_BASE = '../api/';

  // Pickup requests stay local until the map/location work is done.
  // To go live: set this to true AND PICKUP_WRITES_ENABLED to true in config/config.php.
  const PICKUP_SUBMIT_ENABLED = false;

  const TEMP_LOW_C = 15;
  const TEMP_HIGH_C = 40;
  const MAP_ZOOM = 16;
  const TILE_URL = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
  const TILE_ATTRIBUTION = '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors';

  // Static for now (no sensor heartbeat yet)
  const LAST_COMM = { online: '2 mins ago', offline: '4 hrs ago' };

  /* ================= State ================= */
  const state = {
    bins: [],
    binId: null,
    bin: null,
    totalRange: 'today',
    listRange: '30d',
    listFrom: '',
    listTo: '',
    map: null,
  };
  const seq = { bin: 0, total: 0, list: 0 }; // ignore out-of-date responses

  /* ================= Helpers ================= */
  const $ = (sel, root = document) => root.querySelector(sel);
  const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const fixed = (n, d) => Number(n).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const loose = (n, maxD = 2) => Number(n).toLocaleString('en-US', { maximumFractionDigits: maxD });

  async function api(path, { params = {}, method = 'GET', body, background = false } = {}) {
    const url = new URL(API_BASE + path, window.location.href);
    for (const [k, v] of Object.entries(params)) {
      if (v !== '' && v != null) url.searchParams.set(k, v);
    }
    const headers = {};
    if (background) headers['X-Live'] = '1';   // background refresh: doesn't reset the idle timeout
    if (body) {
      headers['Content-Type'] = 'application/json';
      const csrf = document.querySelector('meta[name="csrf-token"]');
      if (csrf) headers['X-CSRF-Token'] = csrf.content;
    }
    const res = await fetch(url, { method, headers, cache: 'no-store', body: body ? JSON.stringify(body) : undefined });
    if (res.status === 401) {
      window.location.href = '../login.php?role=admin';   // session expired
      throw new Error('Your session has expired. Redirecting to the login page...');
    }
    let data = null;
    try { data = await res.json(); } catch (_) { /* not JSON */ }
    if (!res.ok || !data) {
      throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
    }
    return data;
  }

  function showError(message) {
    const el = $('#errorBanner');
    el.textContent = message;
    el.hidden = false;
  }
  const clearError = () => { $('#errorBanner').hidden = true; };

  const toast = (message) => window.BioLoop.toast(message);

  const pad = (n) => String(n).padStart(2, '0');
  const toLocalInput = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
  const toYmd = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
  const parseYmd = (s) => { const [y, m, d] = s.split('-').map(Number); return new Date(y, m - 1, d); };
  const shortDay = (d) => d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });

  /* ================= Bin picker ================= */
  function buildBinMenu() {
    $('#binMenu').innerHTML = state.bins.map((b) => `
      <button type="button" role="menuitemradio" aria-checked="${b.id === state.binId}" data-bin="${esc(b.id)}">
        <span><strong>${esc(b.id)}</strong><small>${esc(b.location)}</small></span>
        ${b.status === 'offline' ? '<svg class="ic" aria-label="Offline"><use href="#i-alert"/></svg>' : ''}
      </button>`).join('');
  }

  function updateBinPicker() {
    const bin = state.bins.find((b) => b.id === state.binId);
    $('#binBtnLabel').textContent = state.binId || 'Select a bin';
    $('#binDot').className = 'dot' + (bin ? ` is-${bin.status}` : '');
    $$('#binMenu button').forEach((b) => b.setAttribute('aria-checked', String(b.dataset.bin === state.binId)));
  }

  function setBinMenuOpen(open) {
    $('#binMenu').hidden = !open;
    $('#binBtn').setAttribute('aria-expanded', String(open));
  }

  /* ================= Bin details ================= */
  async function loadBin() {
    const mine = ++seq.bin;
    try {
      const data = await api('bin.php', { params: { bin_code: state.binId } });
      if (mine !== seq.bin) return;
      clearError();
      renderBin(data.bin, data.predicted);
    } catch (err) {
      if (mine === seq.bin) showError(`Could not load ${state.binId}. ${err.message}`);
    }
  }

  function tempLabel(c) {
    if (c < TEMP_LOW_C) return 'Low';
    if (c > TEMP_HIGH_C) return 'High';
    return 'Normal';
  }

  function renderBin(bin, predicted) {
    state.bin = bin;
    const online = bin.status === 'online';
    document.body.dataset.status = bin.status;

    // status card
    $('#statusName').textContent = bin.id;
    $('#statusWord').textContent = online ? 'Online' : 'Offline';
    $('#statusIcon use').setAttribute('href', online ? '#i-wifi' : '#i-wifi-off');
    $('#statusSub').textContent = online ? `Ready to receive UCO at the ${bin.location.name}` : bin.location.name;
    $('#btnRequestPickup').disabled = false;

    // capacity
    $('#capLiters').textContent = `${loose(bin.volume_l, 1)} L / ${loose(bin.capacity_l, 1)} L`;
    $('#capPct').textContent = `${bin.fill_pct}%`;
    $('#capWeight').textContent = `~${fixed(bin.weight_kg, 2)} kg UCO`;
    $('#gaugeFill').style.height = `${Math.min(100, Math.max(0, bin.fill_pct))}%`;

    // temperature
    $('#tempValue').textContent = fixed(bin.temperature_c, 1);
    $('#tempStatus').textContent = tempLabel(bin.temperature_c);

    // sensor (battery, lid and leak states are static in the markup)
    $('#sensorName').textContent = bin.sensor;
    $('#connText').textContent = online ? 'Connection stable' : 'Connection failed';
    $('#lastComm').textContent = LAST_COMM[bin.status] || '-';

    // feedstock assessment
    $('#waterContent').textContent = `~${fixed(bin.water_content_kg, 2)} kg`;
    const basis = fixed(predicted.basis_weight_kg, 1);
    $('#ffaInitial').textContent = `${fixed(predicted.initial_ffa_pct, 1)} %`;
    $('#ffaPost').textContent = `~${fixed(predicted.post_ffa_pct, 4)} %`;
    $('#ffaBasis1').textContent = `per ${basis} kg`;
    $('#ffaBasis2').textContent = `per ${basis} kg`;
    $('#fameWeight').textContent = `~${fixed(predicted.fame_weight_kg, 2)} kg`;
    $('#fameVolume').textContent = `~${fixed(predicted.fame_volume_l, 2)} L`;
    $('#fameNote').textContent = `* Approximated yield per ${basis} kg of raw UCO feedstock`;

    renderMap(bin.location);
  }

  /* ================= Map ================= */
  function renderMap(loc) {
    const box = $('.map-box');
    if (typeof L === 'undefined') {
      if (!$('.map-note', box)) {
        box.insertAdjacentHTML('afterbegin', '<p class="map-note">The map could not load. Check your internet connection (Leaflet and the OpenStreetMap tiles load from the internet).</p>');
      }
      return;
    }
    const center = [loc.lat, loc.lng];
    if (state.map && state.mapKey === center.join()) return;   // don't undo the user's pan/zoom on refresh
    state.mapKey = center.join();
    if (!state.map) {
      state.map = L.map('map', { zoomControl: true }).setView(center, MAP_ZOOM);
      L.tileLayer(TILE_URL, { maxZoom: 19, attribution: TILE_ATTRIBUTION }).addTo(state.map);
    } else {
      state.map.setView(center, MAP_ZOOM, { animate: true });
    }
    // No pin yet. When you are ready: L.marker(center).addTo(state.map);
    setTimeout(() => state.map.invalidateSize(), 0);
  }

  /* ================= Total deposit ================= */
  async function loadTotals() {
    const mine = ++seq.total;
    try {
      const d = await api('deposit_total.php', { params: { bin_code: state.binId, range: state.totalRange } });
      if (mine !== seq.total) return;
      $('#totalWeight').textContent = `${fixed(d.total_weight_kg, 1)} kg`;
      $('#totalVolume').textContent = `${fixed(d.total_volume_l, 2)} L`;
    } catch (err) {
      if (mine !== seq.total) return;
      $('#totalWeight').textContent = '-';
      $('#totalVolume').textContent = '-';
      showError(`Could not load deposit totals. ${err.message}`);
    }
  }

  /* ================= UCO deposits list ================= */
  function fmtStamp(sql) {
    const d = new Date(sql.replace(' ', 'T'));
    const time = d.toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
    const day = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
    return `${time} \u2022 ${day}`;
  }

  function syncTabs() {
    const custom = state.listRange === 'custom';
    $$('.tabs button').forEach((b) => b.setAttribute('aria-selected', String(!custom && b.dataset.range === state.listRange)));
    $('#calBtn').classList.toggle('is-active', custom);

    const note = $('#rangeNote');
    if (custom) {
      const from = state.listFrom ? shortDay(parseYmd(state.listFrom)) : null;
      const to = state.listTo ? shortDay(parseYmd(state.listTo)) : null;
      note.textContent = from && to ? (from === to ? `Showing ${from}` : `Showing ${from} to ${to}`) : from ? `Showing ${from} onwards` : `Showing up to ${to}`;
      note.hidden = false;
    } else {
      note.hidden = true;
    }
  }

  async function loadList() {
    const mine = ++seq.list;
    const list = $('#depositList');
    syncTabs();
    try {
      const d = await api('deposit_list.php', {
        params: { bin_code: state.binId, range: state.listRange, from: state.listFrom, to: state.listTo },
      });
      if (mine !== seq.list) return;

      if (!d.deposits.length) {
        list.innerHTML = '<li class="list-msg">No deposits in this period.</li>';
        return;
      }
      list.innerHTML = d.deposits.map((x) => `
        <li>
          <div class="dep-src${x.verified ? '' : ' is-unverified'}"><strong>${esc(x.source)}</strong><span>${esc(fmtStamp(x.deposited_at))}</span></div>
          <span class="dep-wt mono">+ ${fixed(x.weight_kg, 1)} kg</span>
        </li>`).join('');
      if (d.truncated) {
        list.insertAdjacentHTML('beforeend', `<li class="list-msg">Showing the latest ${d.limit} deposits.</li>`);
      }
      list.scrollTop = 0;
    } catch (err) {
      if (mine !== seq.list) return;
      list.innerHTML = `<li class="list-msg is-error">Could not load deposits. ${esc(err.message)}</li>`;
    }
  }

  function setDatePopOpen(open) {
    $('#datePop').hidden = !open;
    $('#calBtn').setAttribute('aria-expanded', String(open));
    if (open) $('#dateFrom').focus();
  }

  function applyCustomRange() {
    let from = $('#dateFrom').value;
    let to = $('#dateTo').value;
    if (!from && !to) { toast('Pick at least one date.'); return; }
    if (from && to && from > to) [from, to] = [to, from];
    state.listRange = 'custom';
    state.listFrom = from;
    state.listTo = to;
    setDatePopOpen(false);
    loadList();
  }

  function clearCustomRange() {
    $('#dateFrom').value = '';
    $('#dateTo').value = '';
    state.listFrom = '';
    state.listTo = '';
    state.listRange = '30d';
    setDatePopOpen(false);
    loadList();
  }

  /* ================= Request pickup modal ================= */
  let modalOpener = null;

  function defaultPickupTime() {
    const d = new Date();
    d.setHours(17, 0, 0, 0);
    if (d <= new Date()) { d.setDate(d.getDate() + 1); d.setHours(9, 0, 0, 0); }
    return d;
  }

  function openPickup() {
    const bin = state.bin;
    if (!bin) return;
    modalOpener = document.activeElement;

    $('#pkBin').textContent = bin.id;
    $('#pkLoc').textContent = bin.location.name;
    $('#pkLoad').textContent = `Current Load: ${loose(bin.volume_l, 1)} L (${bin.fill_pct}%)`;
    $('#pkWeight').textContent = `~${fixed(bin.weight_kg, 2)} kg`;

    $('#pkPriority').value = 'standard';
    $('#pkNotes').value = '';
    $('#pkTime').min = toLocalInput(new Date());
    $('#pkTime').value = toLocalInput(defaultPickupTime());
    $('#pkError').hidden = true;

    $('#pickupModal').hidden = false;
    $('#pkPriority').focus();
  }

  function closePickup() {
    $('#pickupModal').hidden = true;
    if (modalOpener) modalOpener.focus();
  }

  async function confirmPickup() {
    const payload = {
      bin_code: state.bin.id,
      priority: $('#pkPriority').value,
      scheduled_time: $('#pkTime').value,
      instructions: $('#pkNotes').value.trim(),
    };

    const err = $('#pkError');
    if (!payload.scheduled_time) {
      err.textContent = 'Choose a preferred collection time.';
      err.hidden = false;
      return;
    }
    if (new Date(payload.scheduled_time) < new Date(Date.now() - 5 * 60 * 1000)) {
      err.textContent = 'The collection time is in the past. Choose a later time.';
      err.hidden = false;
      return;
    }

    // Writes are off for now: log the payload so you can inspect it, then stop.
    if (!PICKUP_SUBMIT_ENABLED) {
      console.info('[BioLoop] Pickup request (NOT sent):', payload);
      closePickup();
      toast('Pickup request not saved yet. Database writes are switched off.');
      return;
    }

    const btn = $('#pickupConfirm');
    btn.disabled = true;
    try {
      const res = await api('pickup_request.php', { method: 'POST', body: payload });
      closePickup();
      toast(`Pickup #${res.pickup_id} requested.`);
    } catch (e) {
      err.textContent = e.message;
      err.hidden = false;
    } finally {
      btn.disabled = false;
    }
  }

  /* ================= Bin switching ================= */
  async function selectBin(id) {
    state.binId = id;
    const url = new URL(window.location.href);
    url.searchParams.set('bin', id);
    history.replaceState(null, '', url);
    updateBinPicker();
    await Promise.all([loadBin(), loadTotals(), loadList()]);
  }

  /* ================= Events ================= */
  function bindEvents() {
    // bin picker
    $('#binBtn').addEventListener('click', () => setBinMenuOpen($('#binMenu').hidden));
    $('#binMenu').addEventListener('click', (e) => {
      const item = e.target.closest('[data-bin]');
      if (!item) return;
      setBinMenuOpen(false);
      if (item.dataset.bin !== state.binId) selectBin(item.dataset.bin);
    });

    // total deposit dropdown
    $('#totalRange').addEventListener('change', (e) => {
      state.totalRange = e.target.value;
      loadTotals();
    });

    // deposit tabs
    $('.tabs').addEventListener('click', (e) => {
      const tab = e.target.closest('[data-range]');
      if (!tab) return;
      state.listRange = tab.dataset.range;
      state.listFrom = '';
      state.listTo = '';
      loadList();
    });

    // calendar popover
    $('#calBtn').addEventListener('click', () => setDatePopOpen($('#datePop').hidden));
    $('#dateApply').addEventListener('click', applyCustomRange);
    $('#dateClear').addEventListener('click', clearCustomRange);
    const today = toYmd(new Date());
    $('#dateFrom').max = today;
    $('#dateTo').max = today;

    // pickup modal
    $('#btnRequestPickup').addEventListener('click', openPickup);
    $('#pickupClose').addEventListener('click', closePickup);
    $('#pickupCancel').addEventListener('click', closePickup);
    $('#pickupConfirm').addEventListener('click', confirmPickup);
    $('#pickupModal').addEventListener('mousedown', (e) => { if (e.target.id === 'pickupModal') closePickup(); });

    // close popups
    document.addEventListener('click', (e) => {
      if (!e.target.closest('#binSelect')) setBinMenuOpen(false);
      if (!e.target.closest('.cal-wrap')) setDatePopOpen(false);
    });
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (!$('#pickupModal').hidden) closePickup();
      setBinMenuOpen(false);
      setDatePopOpen(false);
    });
  }

  /* ================= Live refresh ================= */
  let signature = null;
  async function poll() {
    if (!document.hidden && state.binId) {
      try {
        const ask = (path, params) => api(path, { params, background: true });
        const id = state.binId;
        const [all, one, total, list] = await Promise.all([
          ask('bins.php', {}),
          ask('bin.php', { bin_code: id }),
          ask('deposit_total.php', { bin_code: id, range: state.totalRange }),
          ask('deposit_list.php', { bin_code: id, range: state.listRange, from: state.listFrom, to: state.listTo }),
        ]);
        const now = JSON.stringify([all, one, total, list]);
        if (id === state.binId && now !== signature) {
          signature = now;
          state.bins = all.bins;
          buildBinMenu();
          updateBinPicker();
          await Promise.all([loadBin(), loadTotals(), loadList()]);
        }
        clearError();
      } catch (err) {
        signature = null;
        showError(`Live update failed. ${err.message}`);
      }
    }
    setTimeout(poll, 3000);
  }

  /* ================= Start ================= */
  async function init() {
    bindEvents();
    try {
      const { bins } = await api('bins.php');
      if (!bins.length) { showError('No bins found. Import database/seed.sql to add the sample bins.'); return; }
      state.bins = bins;
      const wanted = new URLSearchParams(window.location.search).get('bin');
      const first = bins.find((b) => b.id === wanted) || bins[0];
      state.binId = first.id;
      buildBinMenu();
      await selectBin(first.id);
      poll();
    } catch (err) {
      $('#binBtnLabel').textContent = 'No data';
      showError(`Could not reach the server. ${err.message}`);
    }
  }

  init();
})();
