/* BioLoop donor pages - header figures, pop-up alerts and shared pieces */
(() => {
  'use strict';
  const { $$, esc, num, pts, stamp, icon, toast, live, openModal, summary } = window.BL;
  let lastSeen = null;

  const nextReward = (s) => s.rewards.find((r) => r.cost > s.points);
  const kindIcon = { points: 'spark', deposits: 'droplet', rewards: 'gift' };
  const statusPill = (st) => ({ verified: '<span class="pill">Verified</span>', pending: '<span class="pill warn">Pending</span>', rejected: '<span class="pill bad">Rejected</span>' }[st]);

  function header(s) {
    $$('[data-unread]').forEach((e) => { e.textContent = s.unread; e.hidden = !s.unread; });
    $$('[data-unread-pill]').forEach((e) => { e.textContent = `${s.unread} new`; e.hidden = !s.unread; });
    $$('[data-points-pill]').forEach((e) => { e.textContent = `${pts(s.points)} pts`; e.hidden = false; });
    const newest = s.notifications.reduce((m, n) => Math.max(m, n.id), 0);
    if (lastSeen !== null && newest > lastSeen && s.alerts.in_app) toast(s.notifications.find((n) => n.id === newest).title);
    lastSeen = newest;
  }

  function showDeposit(d) {
    openModal(`<h2 id="modalTitle">${esc(d.code)}</h2>
      ${summary([['Smart bin', `${d.bin_code} • ${d.location}`], ['Scanned', stamp(d.created_at)], ['Volume', d.liters === null ? (d.status === 'pending' ? 'Waiting for the bin reading' : '—') : `${num(d.liters)} L`],
        ['BioPoints', d.points === null ? '—' : `+${pts(d.points)}`], ['Status', d.status[0].toUpperCase() + d.status.slice(1)]])}
      <div class="actions"><button type="button" class="btn" data-close>Close</button></div>`);
  }

  window.Donor = {
    nextReward, kindIcon, statusPill, showDeposit, icon,
    start: (render) => live('donor/state.php', (s) => { header(s); render(s); }),
  };
})();
