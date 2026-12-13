<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('operator');
$title   = 'Dashboard';
$active  = 'dashboard';
$scripts = ['operator-dashboard.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Hello, <?= h($user['display_name']) ?></h1><p class="muted">Today's collections, batches and deliveries at a glance. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-act="pickup-choose">Log pickup</button><button type="button" class="btn" data-act="batch-new">New batch</button></div>
  </div>

  <div class="stats four">
    <a class="stat" href="#bins"><span class="label">BINS NEEDING PICKUP</span><span class="value"><b id="sBins">–</b></span><small id="sBinsNote">&nbsp;</small></a>
    <a class="stat" href="#verify"><span class="label">DEPOSITS TO VERIFY</span><span class="value"><b id="sPending">–</b></span><small id="sPendingNote">&nbsp;</small></a>
    <a class="stat" href="#batches"><span class="label">ACTIVE BATCHES</span><span class="value"><b id="sBatches">–</b></span><small id="sBatchesNote">&nbsp;</small></a>
    <a class="stat" href="#deliveries"><span class="label">OPEN DELIVERIES</span><span class="value"><b id="sDeliveries">–</b></span><small id="sDeliveriesNote">&nbsp;</small></a>
  </div>

  <div class="grid three">
    <section class="card wide" id="bins"><div class="card-head"><h2>Bin status</h2><span class="muted">Click a bin for details</span></div><ul class="rows" id="binList"></ul></section>
    <section class="card"><div class="card-head"><h2>Today's tasks</h2></div><ul class="rows" id="tasks"></ul></section>
    <section class="card dark" id="batches"><span class="label">BATCH PIPELINE</span><h2 id="pipeTotal">&nbsp;</h2><ul class="rows" id="pipeline"></ul></section>
  </div>

  <div class="grid two even">
    <section class="card" id="verify"><div class="card-head"><h2>Deposits to verify</h2></div><ul class="rows" id="pendingList"></ul></section>
    <section class="card" id="deliveries"><div class="card-head"><h2>Deliveries</h2><button type="button" class="link" data-act="delivery-new">New delivery</button></div><ul class="rows" id="deliveryList"></ul></section>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
