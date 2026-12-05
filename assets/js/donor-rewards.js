/* Rewards: redeem, leaderboard, activity, how it works */
(() => {
  'use strict';
  const { $, esc, num, pts, stamp, html, text, api, openModal, closeModal, summary } = window.BL;
  const D = window.Donor;
  let state; let howShown = false;

  function render(s) {
    state = s;
    const next = D.nextReward(s);
    text('#sPoints', pts(s.points));
    text('#sLiters', num(s.total_liters));
    text('#sRate', num(s.points_per_liter));
    text('#sTier', s.tier);
    html('#claims', (s.claims || []).slice(0, 5).map((c) => `<li class="row"><span class="grow"><b>${esc(c.reward)}</b><small>${esc(c.code)} • ${esc(stamp(c.created_at))}</small></span><b class="${c.status === 'cancelled' ? 'neg' : ''}">${c.status === 'claimed' ? 'Claimed' : c.status === 'cancelled' ? 'Cancelled' : 'Waiting'}</b></li>`).join('') || '<li class="empty">No redemptions yet.</li>');
    text('#sNextNote', next ? `Next: ${next.name} • ${pts(next.cost - s.points)} pts to go` : 'You can redeem every reward.');
    if (s.next_tier) text('#sNextNote', `${$('#sNextNote').textContent} • ${pts(s.next_tier.to_go)} pts to ${s.next_tier.name}`);
    text('#available', `${s.rewards.filter((r) => r.cost <= s.points && !(r.stock !== null && r.stock <= 0)).length} available now`);
    html('#rewards', s.rewards.map((r) => { const out = r.stock !== null && r.stock <= 0; const ok = s.points >= r.cost && !out;
      return `<li><span class="icon-box">${D.icon(ok ? 'gift' : 'lock')}</span><span class="label">${pts(r.cost)} pts</span><b>${esc(r.name)}</b>
        <progress max="${r.cost}" value="${Math.min(s.points, r.cost)}" aria-label="Progress"></progress>
        <button type="button" class="btn" data-reward="${r.id}" data-key="r${r.id}" ${ok ? '' : 'disabled'}>${ok ? 'Redeem' : out ? 'Out of stock' : `${pts(r.cost - s.points)} more pts`}</button></li>`; }).join(''));
    text('#myRank', s.my_rank ? `You are #${s.my_rank}` : 'Not ranked yet');
    html('#board', s.leaderboard.map((l) => `<li class="row ${l.you ? 'you' : ''}"><span class="rank">${l.rank}</span><b class="grow title">${l.you ? 'You • ' : ''}${esc(l.name)}</b><b>${pts(l.points)}</b></li>`).join('') || '<li class="empty">No points earned this month yet.</li>');
    html('#activity', s.activity.slice(0, 8).map((a) => `<li class="row"><span class="grow"><b>${esc(a.title)}</b><small>${esc(a.reference)} • ${esc(stamp(a.created_at))}</small></span><b class="${a.delta < 0 ? 'neg' : ''}">${a.delta > 0 ? '+' : '−'}${pts(Math.abs(a.delta))} pts</b></li>`).join('') || '<li class="empty">No activity yet.</li>');
    if (!howShown) { howShown = true; how(); }
  }

  function how() {
    if (location.hash !== '#how-it-works' || !state) return;
    openModal(`<h2 id="modalTitle">Earn BioPoints for every liter</h2>
      <ol class="steps"><li><b>Scan the bin QR</b><small>Then pour in your used cooking oil.</small></li><li><b>Deposit verified</b><small>An operator checks the volume.</small></li><li><b>Earn BioPoints</b><small>${state.points_per_liter} points for every verified liter.</small></li></ol>
      <div class="actions"><button type="button" class="btn" data-close>Got it</button></div>`, { close: () => history.replaceState(null, '', location.pathname) });
  }

  const refresh = D.start(render);
  window.addEventListener('hashchange', how);
  $('#rewards').addEventListener('click', (e) => {
    const b = e.target.closest('[data-reward]');
    if (!b) return;
    const r = state.rewards.find((x) => x.id === Number(b.dataset.reward));
    openModal(`<h2 id="modalTitle">Redeem ${esc(r.name)}?</h2><p class="muted">Points are deducted as soon as you confirm.</p>
      ${summary([['Cost', `${pts(r.cost)} pts`], ['Current balance', `${pts(state.points)} pts`], ['Balance after', `${pts(state.points - r.cost)} pts`]])}
      <form><p class="error" role="alert" hidden></p><div class="actions"><button type="button" class="btn soft" data-close>Cancel</button><button type="submit" class="btn">Redeem</button></div></form>`, {
      submit: async () => {
        const res = await api('donor/redeem.php', { reward_id: r.id });
        closeModal();
        openModal(`<h2 id="modalTitle" class="center">${esc(res.reward)} redeemed</h2><p class="muted center">Show this code to claim your reward. It stays in Recent activity.</p>
          <div class="code">${esc(res.code)}</div><p class="center">New balance <b>${pts(res.balance)} pts</b></p><div class="actions"><button type="button" class="btn" data-close>Done</button></div>`);
        refresh();
      },
    });
  });
})();
