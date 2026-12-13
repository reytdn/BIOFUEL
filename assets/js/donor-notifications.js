/* Notifications inbox and alert settings */
(() => {
  'use strict';
  const { $, $$, esc, stamp, dayName, time, html, text, api, toast, tabs } = window.BL;
  const D = window.Donor;
  let state; let filter = 'all';

  function render(s) {
    state = s;
    const shown = s.notifications.filter((n) => filter === 'all' || n.kind === filter);
    const groups = { Today: [], Yesterday: [], Earlier: [] };
    shown.forEach((n) => (groups[dayName(n.created_at)] || groups.Earlier).push(n));
    html('#inbox', Object.entries(groups).filter(([, l]) => l.length).map(([g, l]) => `<span class="label group-label">${g.toUpperCase()}</span><ul class="rows">${l.map((n) => `
      <li><button type="button" class="row ${n.read ? '' : 'unread'}" data-note="${n.id}" data-key="n${n.id}"><span class="icon-box">${D.icon(D.kindIcon[n.kind])}</span>
      <span class="grow"><b class="title">${esc(n.title)}</b><small>${esc(n.body)}</small></span><small>${esc(g === 'Earlier' ? stamp(n.created_at) : time(n.created_at))}</small>${n.read ? '' : '<span class="dot" title="Unread"></span>'}</button></li>`).join('')}</ul>`).join('') || '<p class="empty">Nothing here yet.</p>');
    $('#readAll').disabled = !s.unread;
    text('#sUnread', s.unread);
    text('#sUnreadNote', `of ${s.notifications.length} notifications`);
    $$('[data-alert]').forEach((b) => b.setAttribute('aria-checked', String(s.alerts[b.dataset.alert])));
  }

  const refresh = D.start(render);
  const send = async (path, body, done) => { try { await api(path, body); if (done) toast(done); } catch (err) { toast(err.message); } refresh(); };
  tabs('#filters', (v) => { filter = v; if (state) render(state); });
  $('#inbox').addEventListener('click', (e) => { const b = e.target.closest('.unread[data-note]'); if (b) send('donor/notifications.php', { action: 'read', id: Number(b.dataset.note) }); });
  $('#readAll').addEventListener('click', () => send('donor/notifications.php', { action: 'read_all' }, 'All notifications marked as read'));
  $$('[data-alert]').forEach((b) => b.addEventListener('click', () => {
    const value = b.getAttribute('aria-checked') !== 'true';
    b.setAttribute('aria-checked', String(value));
    send('donor/alerts.php', { key: b.dataset.alert, value }, 'Setting saved');
  }));
})();
