/* BioLoop admin dashboard: SmartBins overview + system status line */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);
  const esc = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n) => Number(n).toLocaleString('en-US', { maximumFractionDigits: 1 });

  async function loadBins(background = false) {
    const res = await fetch('../api/bins.php', { cache: 'no-store', headers: background ? { 'X-Live': '1' } : {} });
    if (res.status === 401) { window.location.href = '../login.php?role=admin'; throw new Error('Session expired.'); }
    const data = await res.json().catch(() => null);
    if (!res.ok || !data) throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
    return data.bins;
  }

  /* ---------- "All systems online" line ---------- */
  function renderStatus(bins) {
    const offline = bins.filter((b) => b.status !== 'online').length;
    const dot = $('#sysDot');
    if (!bins.length) { dot.className = 'status-dot'; $('#sysText').textContent = 'No SmartBins registered'; return; }
    if (offline === 0) {
      dot.className = 'status-dot is-ok';
      $('#sysText').textContent = 'All systems online';
    } else {
      dot.className = 'status-dot is-warn';
      $('#sysText').textContent = `${offline} of ${bins.length} SmartBin${bins.length === 1 ? '' : 's'} offline`;
    }
  }

  /* ---------- SmartBins overview window ---------- */
  function renderBins(bins) {
    const offline = bins.filter((b) => b.status !== 'online').length;
    $('#binsCount').textContent = `${bins.length} SmartBin${bins.length === 1 ? '' : 's'}` + (offline ? ` \u2022 ${offline} offline` : '');

    $('#binsList').innerHTML = bins.length ? bins.map((b) => `
      <li>
        <a class="bin-row is-${esc(b.health)}" href="bin-monitoring.php?bin=${encodeURIComponent(b.id)}">
          <span class="bin-info">
            <span class="bin-id">${esc(b.id)}</span>
            <span class="bin-loc"><svg class="ic"><use href="#i-pin"/></svg>${esc(b.location)}</span>
          </span>
          <span class="bin-fill">
            <span class="bin-fill-top"><strong>${num(b.volume_l)} / ${num(b.capacity_l)} L</strong><span>${b.fill_pct}% full</span></span>
            <span class="bin-track"><span class="bin-bar" style="width:${Math.min(100, Math.max(0, b.fill_pct))}%"></span></span>
          </span>
          <span class="pill">${esc(b.health_label)}</span>
          <svg class="ic bin-go"><use href="#i-arrow"/></svg>
        </a>
      </li>`).join('') : '<li class="bins-msg">No SmartBins registered yet.</li>';
  }

  function setBinsOpen(open) {
    $('#binsModal').hidden = !open;
    if (!open) return;
    $('#binsList').innerHTML = '<li class="bins-msg">Loading...</li>';
    $('#binsCount').textContent = '';
    loadBins().then((bins) => { renderStatus(bins); renderBins(bins); })
      .catch((err) => { $('#binsList').innerHTML = `<li class="bins-msg is-error">Could not load SmartBins. ${esc(err.message)}</li>`; });
  }

  $('#openBins').addEventListener('click', () => setBinsOpen(true));
  $('#binsClose').addEventListener('click', () => setBinsOpen(false));
  $('#binsModal').addEventListener('mousedown', (e) => { if (e.target.id === 'binsModal') setBinsOpen(false); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !$('#binsModal').hidden) setBinsOpen(false); });

  /* ---------- Live refresh ---------- */
  let shown = '';
  setInterval(() => {
    if (document.hidden) return;
    loadBins(true).then((bins) => {
      const now = JSON.stringify(bins);
      if (now === shown) return;
      shown = now;
      renderStatus(bins);
      if (!$('#binsModal').hidden) renderBins(bins);
    }).catch(() => { $('#sysDot').className = 'status-dot'; $('#sysText').textContent = 'Status unavailable'; shown = ''; });
  }, 3000);

  /* ---------- On load: fill the status line ---------- */
  loadBins().then(renderStatus).catch(() => {
    $('#sysDot').className = 'status-dot';
    $('#sysText').textContent = 'Status unavailable';
  });
})();
