<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'Rewards';
$active  = 'rewards';
$scripts = ['donor-common.js', 'donor-rewards.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Your Rewards</h1><p class="muted">Earn BioPoints for every liter of used cooking oil you donate. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><a class="btn soft" href="#how-it-works">How it works</a><a class="btn soft" href="donations.php">Deposit history</a></div>
  </div>

  <section class="card dark balance">
    <div><span class="label">YOUR BIOPOINTS</span><div class="big"><b id="sPoints">–</b> pts</div><p id="sNextNote">&nbsp;</p></div>
    <div class="chips"><a class="chip" href="donations.php"><small>Total donated</small><b><span id="sLiters">–</span> L</b></a><div class="chip"><small>Earn rate</small><b><span id="sRate">–</span> pts / L</b></div><div class="chip"><small>Your tier</small><b id="sTier">–</b></div></div>
  </section>

  <div class="grid two">
    <section class="card">
      <div class="card-head"><h2>Redeem rewards</h2><span class="muted" id="available"></span></div>
      <ul class="rewards" id="rewards"></ul>
      <p class="muted">Points are credited once a deposit is verified.</p>
    </section>
    <div class="stack">
      <section class="card"><div class="card-head"><h2>Leaderboard</h2><span class="strong" id="myRank"></span></div><ol class="rows" id="board"></ol><small class="muted">Points earned this month.</small></section>
      <section class="card"><div class="card-head"><h2>My redemptions</h2></div><ul class="rows" id="claims"></ul></section>
      <section class="card"><div class="card-head"><h2>Recent activity</h2></div><ul class="rows" id="activity"></ul></section>
    </div>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
