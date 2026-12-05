<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'Dashboard';
$active  = 'dashboard';
$scripts = ['donor-common.js', 'donor-dashboard.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Hello, <?= h($user['affiliation']) ?></h1><p class="muted">A summary of your donations and BioPoints. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><a class="btn soft" href="scan.php">Scan bin QR</a><a class="btn" href="rewards.php">Redeem rewards</a></div>
  </div>

  <div class="stats four">
    <a class="stat" href="donations.php"><span class="label">TOTAL DONATED</span><span class="value"><b id="sLiters">–</b> L</span><small>Verified used cooking oil</small></a>
    <a class="stat" href="rewards.php"><span class="label">BIOPOINTS</span><span class="value"><b id="sPoints">–</b> pts</span><small id="sPointsNote">&nbsp;</small></a>
    <a class="stat" href="rewards.php"><span class="label">NEXT REWARD</span><span class="value"><b id="sNext">–</b> pts to go</span><small id="sNextNote">&nbsp;</small></a>
    <button type="button" class="stat" id="lastCard"><span class="label">LAST DEPOSIT</span><span class="value"><b id="sLast">–</b> L</span><small id="sLastNote">&nbsp;</small></button>
  </div>

  <div class="grid three">
    <section class="card wide">
      <div class="card-head"><h2>Donation trend</h2>
        <div class="seg" id="trendTabs" role="tablist"><button type="button" role="tab" data-value="weekly" aria-selected="true">Weekly</button><button type="button" role="tab" data-value="monthly" aria-selected="false">Monthly</button></div>
      </div>
      <div class="chart" id="trend"></div>
      <small class="muted">Hover a point for the total. Click it to see the deposits.</small>
    </section>
    <section class="card">
      <div class="card-head"><h2>Recent donations</h2><a class="link" href="donations.php">View all</a></div>
      <ul class="rows" id="recent"></ul>
    </section>
    <section class="card dark">
      <div class="card-head"><h2>Notifications</h2><span class="pill mint" data-unread-pill hidden></span></div>
      <ul class="rows" id="notes"></ul>
      <a class="link foot" href="notifications.php">See all notifications</a>
    </section>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
