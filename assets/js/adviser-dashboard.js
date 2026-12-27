/* BioLoop adviser dashboard: draws the data from api/adviser/dashboard.php and keeps it fresh.
 * The shape of that data is documented in includes/adviser.php. Shared header behaviour is in admin-shell.js. */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const meta = (name) => ($(`meta[name="${name}"]`) || {}).content || '';
  const int = (n) => Number(n || 0).toLocaleString('en-US');

  /* ---------- Greeting: "Good morning / afternoon / evening, Name!" (the visitor's own clock) ---------- */
  const greeting = $('#greeting');
  const hour = new Date().getHours();
  const part = hour < 12 ? 'morning' : hour < 18 ? 'afternoon' : 'evening';
  greeting.textContent = `Good ${part}, ${greeting.dataset.name}!`;

  /* ---------- Dates: "Today • 08:15", "Nov 01 • 18:49" ---------- */
  const toDate = (sql) => new Date(String(sql).replace(' ', 'T'));
  const monthDay = (d) => `${d.toLocaleDateString('en-US', { month: 'short' })} ${String(d.getDate()).padStart(2, '0')}`;
  const clock = (d) => `${String(d.getHours()).padStart(2, '0')}:${String(d.getMinutes()).padStart(2, '0')}`;
  const dayLabel = (d) => (d.toDateString() === new Date().toDateString() ? 'Today' : monthDay(d));

  /* Only touch the page when the markup really changed, so hover and focus survive a refresh. */
  const shown = new WeakMap();
  function paint(el, markup) {
    if (shown.get(el) === markup) return;
    el.innerHTML = markup;
    shown.set(el, markup);
  }

  /* ---------- Pieces ---------- */
  const failingTag = (n) => (n > 0 ? `<span class="tag tag-fail">${int(n)} fail</span>` : '<span class="tag tag-ok">None</span>');
  const statusTag = (s) => (s === 'rejected' ? '<span class="tag tag-fail">Rejected</span>' : s === 'on_hold' ? '<span class="tag tag-hold">On Hold</span>' : '<span class="tag tag-pending">Pending</span>');
  const waiting = (n) => `${int(n)} ${Number(n) === 1 ? 'day' : 'days'}`;

  function renderBatches(rows) {
    paint($('#batchRows'), rows.length ? rows.map((b) => `
      <tr>
        <td class="code">${esc(b.code)}</td>
        <td class="code">${esc(b.source)}</td>
        <td class="code">${int(b.tests_done)} / ${int(b.tests_total)}</td>
        <td>${failingTag(Number(b.failing))}</td>
        <td>${waiting(b.waiting_days)}</td>
        <td>${statusTag(b.status)}</td>
        <td><button class="btn-review" type="button" data-todo>Review</button></td>
      </tr>`).join('') : '<tr class="empty-row"><td colspan="7">No batches waiting for review.</td></tr>');
  }

  function renderFailed(rows) {
    paint($('#failList'), rows.length ? rows.map((t) => {
      const d = toDate(t.at);
      return `
      <li><div class="list-row">
        <span><span class="list-main">${esc(t.name)}</span><span class="list-sub">${esc(t.batch)} &bull; ${esc(monthDay(d))}</span></span>
        <span class="list-value">${esc(t.value)}${t.unit ? ' ' + esc(t.unit) : ''}</span>
      </div></li>`;
    }).join('') : '<li class="list-empty">No failed tests.</li>');
  }

  function renderActivity(rows) {
    paint($('#actList'), rows.length ? rows.map((a) => {
      const d = toDate(a.at);
      return `<li><span class="list-main">${esc(a.text)}</span><span class="list-sub">${esc(dayLabel(d))} &bull; ${esc(clock(d))}</span></li>`;
    }).join('') : '<li class="list-empty">No recent activity.</li>');
  }

  function renderRates(rows) {
    paint($('#rateList'), rows.map((r) => {
      const has = r.rate !== null && r.rate !== undefined;
      const pct = has ? Math.min(100, Math.max(0, Number(r.rate))) : 0;
      return `
      <li>
        <div class="rate-top"><span class="rate-label">${esc(r.label)}</span><span class="rate-pct${has ? '' : ' is-none'}">${has ? Math.round(pct) + '%' : '&ndash;'}</span></div>
        <span class="rate-track" aria-hidden="true"><span class="rate-fill" style="width:${pct}%"></span></span>
      </li>`;
    }).join(''));
  }

  function render(data) {
    $('#sRecords').textContent = int(data.stats.records);
    $('#sPassed').textContent = int(data.stats.passed);
    $('#sFailed').textContent = int(data.stats.failed);
    renderBatches(data.batches);
    renderFailed(data.failed_tests);
    renderActivity(data.activity);
    renderRates(data.passing_rate.rows);
  }

  /* ---------- Loading and live refresh ---------- */
  let seq = 0;
  let timer;

  async function load(background = false) {
    clearTimeout(timer);
    const mine = ++seq;
    const group = $('#rateGroup').value;
    const days = $('#rateDays').value;
    try {
      const res = await fetch(`../api/adviser/dashboard.php?group=${encodeURIComponent(group)}&days=${encodeURIComponent(days)}`, {
        cache: 'no-store',
        headers: background ? { 'X-Live': '1' } : {},   // background refreshes do not count as activity for the idle logout
      });
      if (res.status === 401) { location.href = '../login.php?role=adviser'; return; }
      const data = await res.json().catch(() => null);
      if (!res.ok || !data) throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
      if (mine !== seq) return;   // a newer request (dropdown changed) is already on its way
      $('#banner').hidden = true;
      render(data);
    } catch (err) {
      if (mine !== seq) return;
      $('#banner').textContent = err.message === 'Failed to fetch' ? 'Could not reach the server.' : err.message;
      $('#banner').hidden = false;
    }
    if (!document.hidden) timer = setTimeout(() => load(true), Number(meta('refresh-ms')) || 3000);
  }

  $('#rateGroup').addEventListener('change', () => load());
  $('#rateDays').addEventListener('change', () => load());
  document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else load(true); });

  if (window.ADVISER_INITIAL) render(window.ADVISER_INITIAL);
  load();
})();
