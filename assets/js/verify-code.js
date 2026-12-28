/* BioLoop - countdowns on the login code page. The server enforces both limits; this only shows them. */
(() => {
  'use strict';
  const expiry = document.getElementById('expiry');
  const resend = document.getElementById('resendBtn');
  const start = Date.now();
  const left = Number(expiry.dataset.left);
  const wait = Number(resend.dataset.wait);
  const mmss = (s) => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(s % 60).padStart(2, '0')}`;

  function tick() {
    const gone = Math.floor((Date.now() - start) / 1000);
    const l = Math.max(0, left - gone);
    const w = Math.max(0, wait - gone);
    expiry.textContent = l > 0 ? `Code expires in ${mmss(l)}` : 'This code has expired. Send a new one.';
    document.getElementById('verifyBtn').disabled = l === 0;
    resend.disabled = w > 0;
    resend.textContent = w > 0 ? `Send a new code (${w}s)` : 'Send a new code';
  }
  tick();
  setInterval(tick, 500);
})();
