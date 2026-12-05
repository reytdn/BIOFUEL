/* Scan bin QR and record a deposit */
(() => {
  'use strict';
  const { $, esc, num, html, api, openModal, summary } = window.BL;
  const D = window.Donor;
  const form = $('#depositForm'); const video = $('#video'); const select = $('#binSelect');
  let stream = null; let timer = null;

  const refresh = D.start((s) => {
    const keep = select.value || new URLSearchParams(location.search).get('bin') || '';
    html(select, s.bins.map((b) => `<option value="${esc(b.id)}" ${b.online ? '' : 'disabled'}>${esc(b.id)} • ${esc(b.location)} (${b.online ? `${b.fill_pct}% full` : 'offline'})</option>`).join(''));
    const wanted = [...select.options].find((o) => o.value === keep && !o.disabled) || [...select.options].find((o) => !o.disabled);
    if (wanted) select.value = wanted.value;
  });

  function stop() {
    clearInterval(timer);
    stream?.getTracks().forEach((t) => t.stop());
    stream = null;
    video.hidden = true; $('#idle').hidden = false;
    $('#camBtn').textContent = 'Start camera';
  }

  async function start() {
    $('#camNote').textContent = '';
    try { stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }); }
    catch (_) { $('#camNote').textContent = 'The camera could not be opened (it needs localhost or HTTPS). Choose the bin below.'; return; }
    video.srcObject = stream; video.hidden = false; $('#idle').hidden = true;
    $('#camBtn').textContent = 'Stop camera';
    await video.play().catch(() => {});
    if (!('BarcodeDetector' in window)) { $('#camNote').textContent = 'This browser cannot read QR codes. Choose the bin below.'; return; }
    const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
    timer = setInterval(async () => {
      const codes = await detector.detect(video).catch(() => []);
      const hit = codes.map((c) => c.rawValue.match(/BIN-\d{3}/i)?.[0].toUpperCase()).find(Boolean);
      if (!hit) return;
      stop();
      const option = [...select.options].find((o) => o.value === hit && !o.disabled);
      if (option) { select.value = hit; $('#camNote').textContent = `${hit} selected. Enter the liters.`; form.liters.focus(); }
      else $('#camNote').textContent = `${hit} is not available.`;
    }, 500);
  }
  $('#camBtn').addEventListener('click', () => (stream ? stop() : start()));
  window.addEventListener('pagehide', stop);

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    const error = $('#formError'); const button = form.querySelector('button');
    error.hidden = true; button.disabled = true;
    try {
      if (!form.liters.value) throw new Error('Enter the estimated liters.');
      const r = await api('donor/deposit.php', { bin_id: select.value, liters: Number(form.liters.value) });
      stop(); form.liters.value = '';
      openModal(`<h2 id="modalTitle" class="center">Deposit recorded</h2>${summary([['Deposit', r.code], ['Smart bin', r.bin_id], ['Your estimate', `${num(r.liters)} L`], ['Status', 'Pending verification']])}
        <p class="muted center">BioPoints appear automatically once an operator verifies it.</p><div class="actions"><a class="btn soft" href="donations.php">View donations</a><a class="btn" href="dashboard.php">Done</a></div>`);
      refresh();
    } catch (err) { error.textContent = err.message; error.hidden = false; }
    finally { button.disabled = false; }
  });
})();
