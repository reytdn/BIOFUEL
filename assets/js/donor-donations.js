/* My Donations: filter, sort, month chart, details, CSV */
(() => {
  'use strict';
  const { $, $$, esc, num, pts, stamp, html, text, toast, tabs } = window.BL;
  const D = window.Donor;
  let state; let filter = 'all'; let month = null; let sort = { key: 'created_at', dir: -1 };

  function render(s) {
    state = s;
    text('#sLiters', num(s.total_liters));
    text('#sCount', s.deposits.length);
    text('#sCountNote', `${s.verified_count} verified • ${s.pending_count} pending`);
    text('#sEarned', pts(s.earned));
    text('#sRate', `${s.points_per_liter} pts for every verified liter`);

    const rows = s.deposits
      .filter((d) => (filter === 'all' || d.status === filter) && (!month || d.created_at.startsWith(month)))
      .sort((a, b) => ((a[sort.key] ?? -1) > (b[sort.key] ?? -1) ? 1 : (a[sort.key] ?? -1) < (b[sort.key] ?? -1) ? -1 : 0) * sort.dir);
    html('#tbody', rows.map((d) => `<tr data-code="${esc(d.code)}"><td><button type="button" data-key="${esc(d.code)}">${esc(d.code)}</button></td>
      <td>${esc(stamp(d.created_at))}</td><td>${esc(d.bin_code)} • ${esc(d.location)}</td><td>${d.liters === null ? '—' : `${num(d.liters)} L`}</td>
      <td>${d.points === null ? '—' : `+${pts(d.points)}`}</td><td>${D.statusPill(d.status)}</td></tr>`).join('') || '<tr><td colspan="6" class="empty">No deposits match.</td></tr>');

    const max = Math.max(...s.monthly.map((m) => m.liters), 1);
    html('#months', s.monthly.map((m) => { const h = Math.max(2, (m.liters / max) * 100);
      return `<button type="button" data-month="${m.key}" data-key="${m.key}" aria-pressed="${month === m.key}" title="${m.count} deposit(s)"><b>${num(m.liters)}</b>
        <svg viewBox="0 0 10 100" preserveAspectRatio="none"><rect x="0" width="10" y="${100 - h}" height="${h}" rx="1"/></svg><span>${esc(m.label)}</span></button>`; }).join(''));

    const chip = $('#monthChip');
    chip.hidden = !month;
    if (month) html(chip, `<button type="button" class="pill" data-clear data-key="clear">Month: ${esc(s.monthly.find((m) => m.key === month)?.label || month)} ✕</button>`);

    const next = D.nextReward(s);
    $('#nextCard').hidden = !next;
    if (next) html('#nextCard', `<span class="label">NEXT REWARD</span><h2>${esc(next.name)}</h2><p>${pts(next.cost - s.points)} pts to go • ${pts(next.cost)} pts total</p>
      <progress max="${next.cost}" value="${s.points}"></progress><a class="link" href="rewards.php">View rewards</a>`);
  }
  const again = () => state && render(state);

  D.start(render);
  const setTab = tabs('#filters', (v) => { filter = v; again(); });
  $$('[data-filter]').forEach((b) => b.addEventListener('click', () => { filter = b.dataset.filter; month = null; setTab(filter); again(); }));
  $$('[data-sort]').forEach((b) => b.addEventListener('click', () => { sort = { key: b.dataset.sort, dir: sort.key === b.dataset.sort ? -sort.dir : -1 }; again(); }));
  $('#months').addEventListener('click', (e) => { const b = e.target.closest('[data-month]'); if (b) { month = month === b.dataset.month ? null : b.dataset.month; again(); } });
  $('#monthChip').addEventListener('click', () => { month = null; again(); });
  $('#tbody').addEventListener('click', (e) => { const r = e.target.closest('[data-code]'); if (r) D.showDeposit(state.deposits.find((d) => d.code === r.dataset.code)); });
  $('#csvBtn').addEventListener('click', () => {
    if (!state) return;
    const q = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const lines = [['Deposit', 'Date', 'Smart bin', 'Volume (L)', 'Points', 'Status'], ...state.deposits.map((d) => [d.code, d.created_at, `${d.bin_code} ${d.location}`, d.liters ?? '', d.points ?? '', d.status])];
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob(['﻿' + lines.map((l) => l.map(q).join(',')).join('\r\n')], { type: 'text/csv;charset=utf-8' }));
    a.download = 'donation-history.csv';
    a.click();
    setTimeout(() => URL.revokeObjectURL(a.href), 1000);
    toast('Download started: donation-history.csv');
  });
})();
