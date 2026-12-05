/* BioLoop portals - shared: AJAX, live refresh, header menu, windows, toast, formatting */
(() => {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s);
  const $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const meta = (n) => ($(`meta[name="${n}"]`) || {}).content || '';
  const role = document.body.dataset.role;

  const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const num = (n, d = 1) => Number(n).toLocaleString('en-US', { minimumFractionDigits: d, maximumFractionDigits: d });
  const pts = (n) => Number(n).toLocaleString('en-US');
  const toDate = (sql) => new Date(sql.replace(' ', 'T'));
  function dayName(sql) {
    const d = toDate(sql); const today = new Date(); const yest = new Date(Date.now() - 864e5);
    if (d.toDateString() === today.toDateString()) return 'Today';
    if (d.toDateString() === yest.toDateString()) return 'Yesterday';
    return d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });
  }
  const time = (sql) => toDate(sql).toLocaleTimeString('en-US', { hour: 'numeric', minute: '2-digit' });
  const stamp = (sql) => `${dayName(sql)} • ${time(sql)}`;
  const icon = (id) => `<svg class="ic"><use href="#i-${id}"/></svg>`;

  /* Only touch the page when something really changed, so hover and focus survive refreshes. */
  const cache = new WeakMap();
  function html(el, markup) {
    if (typeof el === 'string') el = $(el);
    if (!el || cache.get(el) === markup) return;
    const key = el.contains(document.activeElement) ? document.activeElement.dataset.key : null;
    el.innerHTML = markup;
    cache.set(el, markup);
    if (key) $(`[data-key="${CSS.escape(key)}"]`, el)?.focus();
  }
  function text(sel, value) { const el = $(sel); if (el && el.textContent !== String(value)) el.textContent = value; }

  /* ---------- Toast ---------- */
  let toastTimer;
  function toast(message) {
    const el = $('#toast');
    el.textContent = message;
    el.classList.add('show');
    clearTimeout(toastTimer);
    toastTimer = setTimeout(() => el.classList.remove('show'), 3500);
  }

  /* ---------- AJAX ---------- */
  async function api(path, body, background = false) {
    const headers = {};
    if (background) headers['X-Live'] = '1';
    if (body) { headers['Content-Type'] = 'application/json'; headers['X-CSRF-Token'] = meta('csrf-token'); }
    let res;
    try {
      res = await fetch(`../api/${path}`, { method: body ? 'POST' : 'GET', headers, body: body ? JSON.stringify(body) : undefined, cache: 'no-store' });
    } catch (_) { throw new Error('Could not reach the server.'); }
    if (res.status === 401) { location.href = `../login.php?role=${role}`; throw new Error('Session expired.'); }
    const data = await res.json().catch(() => null);
    if (!res.ok || !data) throw new Error((data && data.error) || `The server answered with status ${res.status}.`);
    return data;
  }

  /* ---------- Live data: asks the server again every few seconds ---------- */
  function live(path, render) {
    let timer; let seq = 0;
    const flag = (cls, label) => { const el = $('#live'); if (el) { el.className = `live ${cls}`; el.textContent = label; } };
    async function refresh(background = false) {
      clearTimeout(timer);
      const mine = ++seq;
      try {
        const data = await api(path, null, background);
        if (mine !== seq) return;
        $('#banner').hidden = true;
        flag('is-on', 'Live');
        render(data);
      } catch (err) {
        if (mine !== seq) return;
        flag('is-off', 'Reconnecting…');
        $('#banner').textContent = err.message;
        $('#banner').hidden = false;
      }
      if (!document.hidden) timer = setTimeout(() => refresh(true), Number(meta('refresh-ms')) || 3000);
    }
    document.addEventListener('visibilitychange', () => { if (document.hidden) clearTimeout(timer); else refresh(true); });
    refresh();
    return refresh;
  }

  /* ---------- Generic window ---------- */
  let opener = null; let onClose = null;
  function openModal(markup, { submit, close } = {}) {
    if ($('#modal').hidden) opener = document.activeElement;
    onClose = close || null;
    const box = $('#dialog');
    box.innerHTML = markup;
    $('#modal').hidden = false;
    const form = $('form', box);
    if (form && submit) {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const btn = $('button[type="submit"]', form);
        const error = $('.error', form);
        btn.disabled = true;
        try { await submit(Object.fromEntries(new FormData(form)), e.submitter); }
        catch (err) { if (error) { error.textContent = err.message; error.hidden = false; } else toast(err.message); }
        finally { btn.disabled = false; }
      });
    }
    ($('input, select', box) || $('button', box))?.focus();
  }
  function closeModal() {
    if ($('#modal').hidden) return;
    $('#modal').hidden = true;
    opener?.focus?.();
    const done = onClose; onClose = null; done?.();
  }
  const summary = (rows) => `<dl class="summary">${rows.map(([k, v]) => `<div><dt>${esc(k)}</dt><dd>${esc(v)}</dd></div>`).join('')}</dl>`;

  /* ---------- Segmented tabs ---------- */
  function tabs(sel, onPick) {
    const root = $(sel);
    const set = (v) => $$('button', root).forEach((b) => b.setAttribute('aria-selected', String(b.dataset.value === v)));
    root.addEventListener('click', (e) => { const b = e.target.closest('[data-value]'); if (b) { set(b.dataset.value); onPick(b.dataset.value); } });
    return set;
  }

  /* ---------- Header, menu, log out ---------- */
  const setMenu = (open) => { $('#meMenu').hidden = !open; $('#meBtn').setAttribute('aria-expanded', String(open)); };
  $('#meBtn').addEventListener('click', () => setMenu($('#meMenu').hidden));
  $('#logoutBtn').addEventListener('click', () => { setMenu(false); $('#logoutModal').hidden = false; $('#logoutCancel').focus(); });
  $('#logoutCancel').addEventListener('click', () => { $('#logoutModal').hidden = true; });
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.me')) setMenu(false);
    if (e.target.closest('[data-close]')) closeModal();
  });
  document.addEventListener('mousedown', (e) => {
    if (e.target.id === 'modal') closeModal();
    if (e.target.id === 'logoutModal') e.target.hidden = true;
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { setMenu(false); closeModal(); $('#logoutModal').hidden = true; } });

  window.BL = { $, $$, esc, num, pts, toDate, dayName, time, stamp, icon, html, text, toast, api, live, openModal, closeModal, summary, tabs };
})();
