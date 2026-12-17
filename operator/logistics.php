<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All', 'inbound' => 'Inbound', 'outbound' => 'Outbound'];
$filter = pick_filter($opts);
$rows   = orders_list($filter);
$all    = orders_list();
$sched  = array_values(array_filter($all, fn ($d) => $d['status'] === 'scheduled'));
usort($sched, fn ($a, $b) => strcmp($a['scheduled_date'], $b['scheduled_date']));
$transit = array_values(array_filter($all, fn ($d) => $d['status'] === 'in_transit'));
$month  = date('Y-m-01 00:00:00');
$done   = count(array_filter($all, fn ($d) => $d['status'] === 'delivered' && $d['delivered_at'] >= $month));
$next   = $sched[0] ?? null;
$title = 'Logistics'; $active = 'logistics'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Logistics Operations</h1><p class="muted">Inbound collections and outbound deliveries to pilot recipients.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-export="orderTable" data-file="delivery-orders">Export</button><button type="button" class="btn" data-op="order-new">+ New order</button></div>
  </div>
  <div class="stats three">
    <div class="stat plain"><span class="label">SCHEDULED</span><span class="value"><b><?= count($sched) ?></b></span><small><?= $next ? h($next['delivery_code'] . ' • ' . fmt_day($next['scheduled_date'])) : 'Nothing scheduled' ?></small></div>
    <div class="stat plain"><span class="label">IN TRANSIT</span><span class="value"><b><?= count($transit) ?></b></span><small><?= $transit ? h($transit[0]['delivery_code']) : 'Nothing on the road' ?></small></div>
    <div class="stat plain"><span class="label">DELIVERED</span><span class="value"><b><?= $done ?></b></span><small>This month</small></div>
  </div>
  <div class="op-grid side">
    <section class="card">
      <div class="card-head"><h2>Delivery orders</h2><?= seg_links($opts, $filter, 'filter', 'Filter orders') ?></div>
      <div class="table-wrap"><table id="orderTable">
        <thead><tr><th>ORDER</th><th>TYPE</th><th>ROUTE</th><th>BATCH / BIN</th><th>DATE</th><th>STATUS</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $d): [$lab, $cls] = ORDER_STATUS[$d['status']]; ?>
          <tr data-href="order.php?code=<?= h(urlencode($d['delivery_code'])) ?>"><td class="code-cell"><?= h($d['delivery_code']) ?></td><td><?= h(ucfirst($d['order_type'])) ?></td><td><?= h($d['route']) ?></td><td><?= h($d['ref']) ?></td><td><?= h(fmt_day($d['scheduled_date'])) ?></td><td><?= pill($lab, $cls) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="empty">No delivery orders yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <p class="legend">Outbound deliveries go only to approved pilot recipients and are closed when the recipient confirms.</p>
    </section>
    <section class="card dark"><span class="label">NEXT DELIVERY</span>
      <?php if ($next): ?><h2><?= h($next['delivery_code'] . ' • ' . fmt_day($next['scheduled_date'])) ?></h2>
        <p><?= h($next['order_type'] === 'outbound' ? $next['ref'] . ' to ' . strtolower($next['destination']) . '. Ask the recipient to confirm on delivery.' : $next['route'] . '.') ?></p>
        <a class="btn" href="order.php?code=<?= h(urlencode($next['delivery_code'])) ?>">Open order</a>
      <?php else: ?><p>No delivery is scheduled.</p><?php endif; ?>
    </section>
  </div>
<?php
$bins = array_map(fn ($b) => ['code' => $b['code'], 'location' => $b['location']], bins_overview());
$released = array_values(array_filter(batches_list('released'), fn ($b) => true));
?>
<?= page_data(['page' => 'orders', 'bins' => $bins, 'released' => array_map(fn ($b) => ['code' => $b['code'], 'liters' => $b['liters']], $released), 'recipients' => recipients_list()['pilot'], 'hub' => recipients_list()['hub'], 'today' => date('Y-m-d')]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
