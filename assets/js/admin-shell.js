/* BioLoop admin - shared behaviour: navigation drawer, account menu, log out prompt, toast, header date */
(() => {
  'use strict';

  const $ = (sel, root = document) => root.querySelector(sel);

  /* ---------- Toast (other scripts call window.BioLoop.toast) ---------- */
  let toastTimer;
  function toast(message) {
    const el = $('#toast');
    el.textContent = message;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 2600);
  }
  window.BioLoop = Object.assign(window.BioLoop || {}, { toast });

  /* ---------- Date chip: "5  Fri, Oct 2026" ---------- */
  if ($('#dateDay') && $('#dateText')) {
    const d = new Date();
    const weekday = d.toLocaleDateString('en-US', { weekday: 'short' });
    const month = d.toLocaleDateString('en-US', { month: 'short' });
    $('#dateDay').textContent = d.getDate();
    $('#dateText').textContent = `${weekday}, ${month} ${d.getFullYear()}`;
  }

  /* ---------- Navigation drawer ---------- */
  function setDrawer(open) {
    document.body.classList.toggle('drawer-open', open);
    $('#navBtn').setAttribute('aria-expanded', String(open));
    $('#navBtn').setAttribute('aria-label', open ? 'Close navigation' : 'Open navigation');
  }
  $('#navBtn').addEventListener('click', () => setDrawer(!document.body.classList.contains('drawer-open')));
  $('#drawerOverlay').addEventListener('click', () => setDrawer(false));

  /* ---------- Account menu ---------- */
  function setAccount(open) {
    $('#accountPop').hidden = !open;
    $('#accountBtn').setAttribute('aria-expanded', String(open));
  }
  $('#accountBtn').addEventListener('click', () => setAccount($('#accountPop').hidden));

  /* ---------- Log out prompt ---------- */
  function setLogout(open) {
    $('#logoutModal').hidden = !open;
    if (open) { setAccount(false); $('#logoutModal [data-logout-cancel]').focus(); }
  }
  $('[data-logout]').addEventListener('click', () => setLogout(true));
  $('[data-logout-cancel]').addEventListener('click', () => setLogout(false));
  $('#logoutModal').addEventListener('mousedown', (e) => { if (e.target.id === 'logoutModal') setLogout(false); });

  /* ---------- Items that exist in the design but have no page yet ---------- */
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-todo]')) toast('Coming soon.');
    if (!e.target.closest('#account')) setAccount(false);
  });

  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    if (!$('#logoutModal').hidden) setLogout(false);
    setAccount(false);
    setDrawer(false);
  });
})();
