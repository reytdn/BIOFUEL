<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();

$shellTitle  = 'Logistics';
$shellActive = 'logistics';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Logistics Operations - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/admin-donor-rewards.css">
  <link rel="stylesheet" href="../assets/css/admin-logistics.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>

<main class="rw lg">
  <div class="banner-error" id="errorBanner" role="alert" hidden></div>

  <div class="rw-head">
    <div>
      <h1>Logistics Operations</h1>
      <p class="rw-sub">Inbound collections and outbound deliveries to pilot recipients. Shared live with the operators. <span class="live" id="live">Connecting…</span></p>
    </div>
    <div class="rw-actions">
      <button class="pill" id="exportBtn" type="button">Export</button>
      <button class="pill solid" id="newOrder" type="button">+ New order</button>
    </div>
  </div>

  <section class="stats four" aria-label="Summary">
    <div class="stat"><span class="stat-label">Scheduled</span><b id="stScheduled">–</b><small id="stScheduledNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">In transit</span><b id="stTransit">–</b><small id="stTransitNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">Delivered</span><b id="stDelivered">–</b><small>This month</small></div>
    <div class="stat"><span class="stat-label">Awaiting release</span><b id="stRelease">–</b><small>Batches ready for your approval</small></div>
  </section>

  <div class="rw-grid">
    <section class="card" aria-labelledby="ordTitle">
      <div class="card-head">
        <h2 id="ordTitle">Delivery orders</h2>
        <div class="seg" id="typeSeg" role="group" aria-label="Order type">
          <button type="button" data-type="all" class="on">All</button><button type="button" data-type="inbound">Inbound</button><button type="button" data-type="outbound">Outbound</button>
        </div>
      </div>
      <div class="table-wrap">
        <table class="tbl" id="orderTable">
          <thead><tr><th>Order</th><th>Type</th><th>Route</th><th>Batch / Bin</th><th>Date</th><th>Created by</th><th>Status</th></tr></thead>
          <tbody id="orderRows"><tr><td colspan="7" class="empty">Loading…</td></tr></tbody>
        </table>
      </div>
      <p class="lg-note">Outbound deliveries go only to approved pilot recipients and are closed when the recipient confirms.</p>
    </section>

    <aside class="rw-col side">
      <section class="rule" aria-labelledby="relTitle">
        <div class="rule-top"><span class="rule-label" id="relTitle">FINAL RELEASE</span></div>
        <p class="rule-note">Batches that finished QC and blending wait here for the Admin's approval.</p>
        <ul class="lg-release" id="releaseList"><li class="lg-empty">Loading…</li></ul>
      </section>
    </aside>
  </div>
</main>

<div class="shell-modal" id="rwModal" hidden>
  <div class="rw-dialog" id="rwDialog" role="dialog" aria-modal="true" aria-labelledby="rwDialogTitle"></div>
</div>

<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/admin-logistics.js"></script>
</body>
</html>
