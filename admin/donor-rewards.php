<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();   // not signed in -> login page; signed in but not an admin -> their own home

$shellTitle  = 'Donor Rewards';
$shellActive = 'donor-rewards';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Donor Reward System - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/admin-donor-rewards.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>

<main class="rw">
  <div class="banner-error" id="errorBanner" role="alert" hidden></div>

  <div class="rw-head">
    <div>
      <h1>Donor Reward System</h1>
      <p class="rw-sub">Recognize and reward donors for every verified deposit. <span class="live" id="live">Connecting…</span></p>
    </div>
    <div class="rw-actions">
      <div class="menu-wrap" id="exportWrap">
        <button class="pill" id="exportBtn" type="button" aria-haspopup="menu" aria-expanded="false">Export</button>
        <div class="menu" id="exportMenu" role="menu" hidden>
          <a role="menuitem" id="exportDonors" href="#">Donor ranking (CSV)</a>
          <a role="menuitem" id="exportClaims" href="#">Redemptions (CSV)</a>
        </div>
      </div>
      <button class="pill solid" id="addReward" type="button">+ Add Reward</button>
    </div>
  </div>

  <div class="rw-grid">
    <div class="rw-col">
      <section class="stats" aria-label="Summary">
        <div class="stat"><span class="stat-label">Active donors</span><b id="stActive">–</b><small id="stActiveNote">&nbsp;</small></div>
        <div class="stat"><span class="stat-label">Points issued</span><b id="stIssued">–</b><small id="stIssuedNote">From verified deposits</small></div>
        <div class="stat"><span class="stat-label">Rewards redeemed</span><b id="stRedeemed">–</b><small id="stRedeemedNote">&nbsp;</small></div>
      </section>

      <section class="card" aria-labelledby="topTitle">
        <div class="card-head">
          <h2 id="topTitle">Top Donors</h2>
          <input class="search" id="donorSearch" type="search" placeholder="Search donor" aria-label="Search donors">
          <div class="seg" id="rangeSeg" role="group" aria-label="Period">
            <button type="button" data-range="week">Week</button>
            <button type="button" data-range="month" class="on">Month</button>
            <button type="button" data-range="all">All time</button>
          </div>
        </div>
        <div class="table-wrap">
          <table class="tbl">
            <thead><tr><th>#</th><th>Donor</th><th class="num">UCO</th><th class="num">Points</th><th class="num">Balance</th><th>Tier</th><th></th></tr></thead>
            <tbody id="donorRows"><tr><td colspan="7" class="empty">Loading…</td></tr></tbody>
          </table>
        </div>
      </section>

      <section class="card" aria-labelledby="claimTitle">
        <div class="card-head">
          <h2 id="claimTitle">Redemptions</h2>
          <span class="badge-count" id="pendingCount" hidden></span>
        </div>
        <ul class="claims" id="claimList"><li class="empty">Loading…</li></ul>
      </section>
    </div>

    <aside class="rw-col side">
      <section class="rule" aria-labelledby="ruleTitle">
        <div class="rule-top">
          <span class="rule-label" id="ruleTitle">POINTS RULE</span>
          <button class="link-btn" id="editRule" type="button">Edit</button>
        </div>
        <p class="rule-big" id="ruleBig">– points per liter</p>
        <p class="rule-note">Points are credited once a deposit is verified.</p>
        <ul class="tier-list" id="tierList"></ul>
      </section>

      <section class="card" aria-labelledby="catTitle">
        <div class="card-head"><h2 id="catTitle">Rewards Catalog</h2></div>
        <ul class="catalog" id="catalog"><li class="empty">Loading…</li></ul>
      </section>
    </aside>
  </div>
</main>

<div class="shell-modal" id="rwModal" hidden>
  <div class="rw-dialog" id="rwDialog" role="dialog" aria-modal="true" aria-labelledby="rwDialogTitle"></div>
</div>

<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/admin-donor-rewards.js"></script>
</body>
</html>
