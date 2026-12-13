/* Donor dashboard */
(() => {
  'use strict';
  const { $, esc, num, pts, stamp, html, text, api, openModal, summary, tabs } = window.BL;
  const D = window.Donor;
  let state; let period = 'weekly';

  function chart(data) {
    const W = 560, H = 230, pad = 30, top = 35, base = 190;
    const max = Math.max(...data.map((p) => p.liters), 1) * 1.1;
    const x = (i) => pad + (i * (W - 2 * pad)) / Math.max(data.length - 1, 1);
    const y = (v) => base - (v / max) * (base - top);
    const line = data.map((p, i) => `${i ? 'L' : 'M'}${x(i).toFixed(1)} ${y(p.liters).toFixed(1)}`).join(' ');
    return `<svg viewBox="0 0 ${W} ${H}" aria-label="Liters donated, ${period}">
      ${[45, 95, 145, base].map((v) => `<line class="gridline" x1="10" x2="${W - 10}" y1="${v}" y2="${v}"/>`).join('')}
      <path class="area" d="${line} L${x(data.length - 1)} ${base} L${x(0)} ${base} Z"/><path class="line" d="${line}"/>
      ${data.map((p, i) => `<g class="point" tabindex="0" role="button" data-index="${i}" data-key="pt${i}" aria-label="${esc(p.label)}: ${num(p.liters)} liters">
        <circle class="hit" cx="${x(i)}" cy="${y(p.liters)}" r="16"/><circle cx="${x(i)}" cy="${y(p.liters)}" r="4.5"/>
        <text class="tip" x="${x(i)}" y="${y(p.liters) - 12}">${num(p.liters)} L</text></g><text x="${x(i)}" y="218">${esc(p.label)}</text>`).join('')}
    </svg>`;
  }

  function openPoint(i) {
    const p = state[period][i];
    const list = state.deposits.filter((d) => {
      if (d.status !== 'verified') return false;
      if (period === 'monthly') return d.created_at.startsWith(p.key);
      const t = window.BL.toDate(d.created_at); const from = new Date(`${p.key}T00:00:00`); const to = new Date(from); to.setDate(to.getDate() + 7);
      return t >= from && t < to;
    });
    openModal(`<h2 id="modalTitle">${period === 'weekly' ? 'Week of ' : ''}${esc(p.label)}</h2><p class="muted">${num(p.liters)} L from ${p.count} verified deposit(s)</p>
      ${list.length ? summary(list.map((d) => [`${d.code} • ${stamp(d.created_at)}`, `${num(d.liters)} L`])) : '<p class="empty">No verified deposits in this period.</p>'}
      <div class="actions"><button type="button" class="btn" data-close>Close</button></div>`);
  }

  function render(s) {
    state = s;
    const next = D.nextReward(s);
    const last = s.deposits[0];
    const lastCredit = s.activity.find((a) => a.delta > 0);
    text('#sLiters', num(s.total_liters));
    text('#sPoints', pts(s.points));
    text('#sPointsNote', lastCredit ? `+${pts(lastCredit.delta)} pts from ${lastCredit.reference}` : 'No points yet');
    text('#sNext', next ? pts(next.cost - s.points) : '0');
    text('#sNextNote', next ? `${next.name} (${pts(next.cost)} pts)` : 'Every reward is available');
    text('#sLast', last && last.liters !== null ? num(last.liters) : (last ? '—' : '0.0'));
    text('#sLastNote', last ? `${stamp(last.created_at)} • ${last.status}` : 'No deposits yet');
    html('#trend', chart(s[period]));
    html('#recent', s.deposits.slice(0, 4).map((d) => `<li><button type="button" class="row" data-code="${esc(d.code)}" data-key="${esc(d.code)}">
      <span class="icon-box">${D.icon(d.status === 'verified' ? 'check' : d.status === 'pending' ? 'clock' : 'x')}</span>
      <span class="grow"><b>${esc(d.code)}</b><small>${esc(stamp(d.created_at))} • ${esc(d.status)}</small></span><b>${d.liters === null ? '—' : `${num(d.liters)} L`}</b></button></li>`).join('') || '<li class="empty">No deposits yet.</li>');
    html('#notes', s.notifications.slice(0, 3).map((n) => `<li><button type="button" class="row ${n.read ? '' : 'unread'}" data-note="${n.id}" data-key="n${n.id}">
      <span class="icon-box">${D.icon(D.kindIcon[n.kind])}</span><span class="grow"><b class="title">${esc(n.title)}</b><small>${esc(n.body)}</small></span>${n.read ? '' : '<span class="pill mint">new</span>'}</button></li>`).join('') || '<li class="empty">Nothing yet.</li>');
  }

  const refresh = D.start(render);
  tabs('#trendTabs', (v) => { period = v; if (state) render(state); });
  $('#trend').addEventListener('click', (e) => { const g = e.target.closest('[data-index]'); if (g) openPoint(Number(g.dataset.index)); });
  $('#trend').addEventListener('keydown', (e) => { const g = e.target.closest('[data-index]'); if (g && (e.key === 'Enter' || e.key === ' ')) { e.preventDefault(); openPoint(Number(g.dataset.index)); } });
  $('#recent').addEventListener('click', (e) => { const b = e.target.closest('[data-code]'); if (b) D.showDeposit(state.deposits.find((d) => d.code === b.dataset.code)); });
  $('#lastCard').addEventListener('click', () => { if (state?.deposits[0]) D.showDeposit(state.deposits[0]); });
  $('#notes').addEventListener('click', async (e) => {
    const b = e.target.closest('[data-note]');
    if (!b) return;
    const n = state.notifications.find((x) => x.id === Number(b.dataset.note));
    openModal(`<h2 id="modalTitle">${esc(n.title)}</h2><p>${esc(n.body)}</p><p class="muted">${esc(stamp(n.created_at))}</p><div class="actions"><button type="button" class="btn" data-close>Close</button></div>`);
    if (!n.read) { try { await api('donor/notifications.php', { action: 'read', id: n.id }); refresh(); } catch (err) { window.BL.toast(err.message); } }
  });
})();
