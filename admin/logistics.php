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

  <div class="lg-bar">
    <div><p class="lg-crumb">Admin / Logistics operations <span class="live" id="live">Connecting…</span></p>
      <div id="viewSeg" role="group" aria-label="Logistics view"><button type="button" data-view="overview" class="on">Overview</button><button type="button" data-view="pickups">Pickup</button><button type="button" data-view="deliveries">Delivery</button></div></div>
    <div class="rw-actions">
      <button class="pill" id="exportBtn" type="button">Export</button>
      <button class="pill solid" id="newPickup" type="button">New pickup</button>
      <button class="pill solid" id="newOrder" type="button">New delivery</button>
    </div>
  </div>

  <div id="overView" class="lg-split">
    <div class="lg-left">
      <div class="lg-tiles" id="ovStats"></div>
      <h2>Active tasks</h2>
      <div class="table-wrap"><table class="tbl" id="taskTable"><thead><tr><th>Task ID</th><th>Route</th><th>Planned</th><th>Status</th></tr></thead><tbody id="taskRows"></tbody></table></div>
    </div>
    <div class="lg-mapslot" data-slot="overview"><div id="lgMap"></div></div>
  </div>

  <div id="pickupView" class="lg-page" hidden>
  <div class="lg-top">
  <section class="stats four" aria-label="Pickup summary">
    <div class="stat"><span class="stat-label">Open pickups</span><b id="pkOpen">–</b><small id="pkOpenNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">Collected</span><b id="pkDone">–</b><small>This month</small></div>
    <div class="stat"><span class="stat-label">Late</span><b id="pkLate">–</b><small>Open past the planned time</small></div>
  </section>
    <div class="card lg-mapslot" data-slot="pickups"></div>
  </div>
  <section class="card" aria-labelledby="pkTitle">
    <div class="card-head"><h2 id="pkTitle">Pickup requests</h2>
      <div class="seg" id="pkSeg" role="group" aria-label="Pickup status"><button type="button" data-pk="all" class="on">All</button><button type="button" data-pk="open">Open</button><button type="button" data-pk="late">Late</button><button type="button" data-pk="collected">Collected</button><button type="button" data-pk="cancelled">Cancelled</button></div>
    </div>
    <div class="table-wrap">
      <table class="tbl" id="pickupTable">
        <thead><tr><th>Pickup</th><th>Planned for</th><th>Collected</th><th>Batch</th><th>Status</th><th></th></tr></thead>
        <tbody id="pickupRows"><tr><td colspan="6" class="empty">Loading…</td></tr></tbody>
      </table>
    </div>
    <p class="lg-note">A pickup is Late while it is still open after its planned time. It can still go en route and be collected, or be rescheduled or cancelled. Once collected, the oil goes into a batch, and only a Released batch is delivered.</p>
  </section>
  </div>

  <div id="deliveryView" class="lg-page" hidden>
  <div class="lg-top">
  <section class="stats four" aria-label="Summary">
    <div class="stat"><span class="stat-label">Scheduled</span><b id="stScheduled">–</b><small id="stScheduledNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">In transit</span><b id="stTransit">–</b><small id="stTransitNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">Delivered</span><b id="stDelivered">–</b><small>This month</small></div>
    <div class="stat"><span class="stat-label">Awaiting release</span><b id="stRelease">–</b><small>Batches ready for your approval</small></div>
  </section>
    <div class="card lg-mapslot" data-slot="deliveries"></div>
  </div>

  <div class="rw-grid">
    <section class="card" aria-labelledby="ordTitle">
      <div class="card-head">
        <h2 id="ordTitle">Delivery orders</h2>
        <div class="seg" id="typeSeg" role="group" aria-label="Order status">
          <button type="button" data-type="all" class="on">All</button><button type="button" data-type="scheduled">Scheduled</button><button type="button" data-type="in_transit">In transit</button><button type="button" data-type="delivered">Delivered</button>
        </div>
      </div>
      <div class="table-wrap">
        <table class="tbl" id="orderTable">
          <thead><tr><th>Order</th><th>Route</th><th>Batch</th><th>Date</th><th>Created by</th><th>Status</th></tr></thead>
          <tbody id="orderRows"><tr><td colspan="6" class="empty">Loading…</td></tr></tbody>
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
  </div>
</main>

<div class="shell-modal" id="rwModal" hidden>
  <div class="rw-dialog" id="rwDialog" role="dialog" aria-modal="true" aria-labelledby="rwDialogTitle"></div>
</div>

<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/admin-logistics.js"></script>
<script src="../assets/js/ops-map.js"></script>
</body>
</html>
