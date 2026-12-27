<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All', 'scheduled' => 'Scheduled', 'in_transit' => 'In transit', 'delivered' => 'Delivered'];
$views  = ['pickups' => 'Pickups', 'deliveries' => 'Deliveries'];
$view   = pick_filter($views, 'view');
$filter = pick_filter($opts);
$pkOpts = ['all' => 'All', 'open' => 'Open', 'late' => 'Late', 'collected' => 'Collected', 'cancelled' => 'Cancelled'];
$pk     = pick_filter($pkOpts, 'pickups');
$pickups = pickup_requests($pk);
$allPk  = pickup_requests();
$pkOpen = array_values(array_filter($allPk, fn ($r) => in_array($r['pickup_status'], ['scheduled', 'en_route'], true)));
$pkNext = $pkOpen ? $pkOpen[count($pkOpen) - 1] : null;   // the open one planned earliest
$pkDone = count(array_filter($allPk, fn ($r) => $r['pickup_status'] === 'collected' && $r['pickup_collected_time'] >= date('Y-m-01 00:00:00')));
$pkLate = count(array_filter($allPk, fn ($r) => $r['late']));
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
    <div><h1>Logistics Operations</h1><p class="muted"><?= $view === 'pickups' ? 'Collections from the bins: requested, scheduled, en route and collected.' : 'Deliveries of released UCO batches to pilot recipients.' ?></p></div>
    <div class="heading-actions"><?= seg_links($views, $view, 'view', 'Logistics view') ?>
      <?php if ($view === 'pickups'): ?><button type="button" class="btn soft" data-export="pickupTable" data-file="pickups">Export</button><button type="button" class="btn soft" data-op="pickup">Log pickup</button><button type="button" class="btn" data-op="pickup-request">Request pickup</button>
      <?php else: ?><button type="button" class="btn soft" data-export="orderTable" data-file="delivery-orders">Export</button><button type="button" class="btn" data-op="order-new">+ New order</button><?php endif; ?></div>
  </div>
  <style>
    .op-top { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 3fr); gap: 16px; margin-bottom: 20px; }
    .op-top .stats { grid-template-columns: repeat(2, minmax(0, 1fr)); margin: 0; }
    .op-top .stats > :last-child { grid-column: 1 / -1; }
    .op-map { position: relative; isolation: isolate; min-height: 320px; overflow: hidden; border-radius: 24px; background: #fff; }
    #lgMap { position: absolute; inset: 0; }
    #lgMap h2, #lgMap .map-filter { display: none; }
    #lgMap > div:last-child { height: 100% !important; }
    #lgMap .map-note { position: absolute; z-index: 1000; bottom: 24px; left: 14px; background: #fff; }
    @media (max-width: 900px) { .op-top { grid-template-columns: minmax(0, 1fr); } }
  </style>
<?php if ($view === 'pickups'): ?>
  <div class="op-top">
  <div class="stats three">
    <div class="stat plain"><span class="label">OPEN PICKUPS</span><span class="value"><b><?= count($pkOpen) ?></b></span><small><?= $pkNext ? h($pkNext['pickup_code'] . ' • ' . fmt_when($pkNext['pickup_scheduled_time'])) : 'Nothing scheduled' ?></small></div>
    <div class="stat plain"><span class="label">COLLECTED</span><span class="value"><b><?= $pkDone ?></b></span><small>This month</small></div>
    <div class="stat plain"><span class="label">LATE</span><span class="value"><b><?= $pkLate ?></b></span><small><?= $pkLate ? 'Open past the planned time' : 'Nothing late' ?></small></div>
  </div>
    <div class="op-map"><div id="lgMap" data-only="inbound"></div></div>
  </div>
  <section class="card">
    <div class="card-head"><h2>Pickup requests</h2><?= seg_links($pkOpts, $pk, 'pickups', 'Filter pickups', ['view' => 'pickups']) ?></div>
    <div class="table-wrap"><table id="pickupTable">
      <thead><tr><th>PICKUP</th><th>PLANNED FOR</th><th>COLLECTED</th><th>BATCH</th><th>STATUS</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($pickups as $r): [$lab, $cls] = PICKUP_STATUS[$r['pickup_status']]; ?>
        <tr<?= $r['batch_code'] ? ' data-href="batch.php?code=' . h(urlencode(explode(', ', $r['batch_code'])[0])) . '"' : '' ?>>
          <td><span class="code-cell"><?= h($r['pickup_code']) ?></span><small class="sub"><?= h($r['bin_code'] . ' • ' . $r['location_name']) ?></small></td>
          <td><?= h(fmt_when($r['pickup_scheduled_time'])) ?><small class="sub">Requested <?= h(fmt_when($r['pickup_requested_at'])) ?></small></td>
          <td><?php if ($r['pickup_collected_time']): ?><?= h(fmt_when($r['pickup_collected_time'])) ?><small class="sub"><?= $r['liters'] !== null ? h(fmt_num((float) $r['liters'])) . ' L' : '' ?></small><?php else: ?><span class="muted">—</span><?php endif; ?></td>
          <td><?= $r['batch_code'] ? h($r['batch_code']) : '<span class="muted">' . ($r['pickup_status'] === 'collected' ? 'Not in a batch yet' : '—') . '</span>' ?></td>
          <td><span class="pills"><?= pill($lab, $cls) ?><?= ($r['late'] || $r['collected_late']) ? pill('Late', 'bad') : '' ?></span></td>
          <td><?php if (in_array($r['pickup_status'], ['scheduled', 'en_route'], true)): ?><div class="row-actions">
            <?php if ($r['pickup_status'] === 'scheduled'): ?><button type="button" class="btn soft small" data-op="pickup-enroute" data-code="<?= h($r['pickup_code']) ?>">En route</button><?php endif; ?>
            <button type="button" class="btn small" data-op="pickup" data-code="<?= h($r['pickup_code']) ?>" data-bin="<?= h($r['bin_code']) ?>">Log pickup</button>
            <button type="button" class="btn soft small" data-op="pickup-reschedule" data-code="<?= h($r['pickup_code']) ?>" data-when="<?= h(date('Y-m-d\TH:i', strtotime($r['pickup_scheduled_time']))) ?>" data-priority="<?= h($r['pickup_priority']) ?>">Reschedule</button>
            <button type="button" class="btn soft small" data-op="pickup-cancel" data-code="<?= h($r['pickup_code']) ?>">Cancel</button></div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$pickups): ?><tr><td colspan="6" class="empty">No pickups here yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <p class="legend">A pickup is Late while it is still open after its planned time. It can still go en route and be logged as collected (it is then marked late), or be rescheduled or cancelled. A pickup ends when the bin is emptied; the oil then goes into a batch, and only a Released batch is delivered.</p>
  </section>
<?= page_data(['page' => 'pickups', 'bins' => bins_overview(), 'open_bins' => open_pickup_bins()]) ?>
<?php else: ?>
  <div class="op-top">
  <div class="stats three">
    <div class="stat plain"><span class="label">SCHEDULED</span><span class="value"><b><?= count($sched) ?></b></span><small><?= $next ? h($next['delivery_code'] . ' • ' . fmt_day($next['scheduled_date'])) : 'Nothing scheduled' ?></small></div>
    <div class="stat plain"><span class="label">IN TRANSIT</span><span class="value"><b><?= count($transit) ?></b></span><small><?= $transit ? h($transit[0]['delivery_code']) : 'Nothing on the road' ?></small></div>
    <div class="stat plain"><span class="label">DELIVERED</span><span class="value"><b><?= $done ?></b></span><small>This month</small></div>
  </div>
    <div class="op-map"><div id="lgMap" data-only="outbound"></div></div>
  </div>
  <div class="op-grid side">
    <section class="card">
      <div class="card-head"><h2>Delivery orders</h2><?= seg_links($opts, $filter, 'filter', 'Filter orders', ['view' => 'deliveries']) ?></div>
      <div class="table-wrap"><table id="orderTable">
        <thead><tr><th>ORDER</th><th>ROUTE</th><th>BATCH</th><th>DATE</th><th>STATUS</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $d): [$lab, $cls] = ORDER_STATUS[$d['status']]; ?>
          <tr data-href="order.php?code=<?= h(urlencode($d['delivery_code'])) ?>"><td class="code-cell"><?= h($d['delivery_code']) ?></td><td><?= h($d['route']) ?></td><td><?= h($d['ref']) ?></td><td><?= h(fmt_day($d['scheduled_date'])) ?></td><td><?= pill($lab, $cls) ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="5" class="empty">No delivery orders yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <p class="legend">Deliveries go only to approved pilot recipients and are closed when the recipient confirms.</p>
    </section>
    <section class="card dark"><span class="label">NEXT DELIVERY</span>
      <?php if ($next): ?><h2><?= h($next['delivery_code'] . ' • ' . fmt_day($next['scheduled_date'])) ?></h2>
        <p><?= h($next['ref'] . ' to ' . strtolower($next['destination']) . '. Ask the recipient to confirm on delivery.') ?></p>
        <a class="btn" href="order.php?code=<?= h(urlencode($next['delivery_code'])) ?>">Open order</a>
      <?php else: ?><p>No delivery is scheduled.</p><?php endif; ?>
    </section>
  </div>
<?php
$released = array_values(array_filter(batches_list('released'), fn ($b) => true));
?>
<?= page_data(['page' => 'orders', 'released' => array_map(fn ($b) => ['code' => $b['code'], 'liters' => $b['liters']], $released), 'recipients' => recipients_list()['pilot'], 'today' => date('Y-m-d')]) ?>
<?php endif; ?>
<?php $scripts = array_merge($scripts ?? [], ['ops-map.js']); require __DIR__ . '/../includes/portal_bottom.php'; ?>
