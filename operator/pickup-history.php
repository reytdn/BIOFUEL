<?php
require_once __DIR__ . '/../includes/operator_page.php';
$bins   = bins_overview();
$opts   = ['all' => 'All'] + array_combine(array_column($bins, 'code'), array_column($bins, 'code'));
$filter = pick_filter($opts, 'bin');
$rows   = pickups_list($filter);
$all    = pickups_list();
$monthStart = date('Y-m-01 00:00:00');
$month  = array_filter($all, fn ($r) => $r['pickup_collected_time'] >= $monthStart);
$kg     = array_sum(array_column($month, 'kg'));
$last   = $all[0] ?? null;
$title = 'Pickup history'; $active = 'bins'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Pickup history</h1><p class="muted">Every collection logged by the team, with its Batch ID.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-export="pickupTable" data-file="pickup-history">Export</button><button type="button" class="btn" data-op="pickup">Log pickup</button></div>
  </div>
  <div class="stats three">
    <div class="stat plain"><span class="label">PICKUPS THIS MONTH</span><span class="value"><b><?= count($month) ?></b></span><small>Since <?= h(date('M 1')) ?></small></div>
    <div class="stat plain"><span class="label">COLLECTED</span><span class="value"><b><?= h(fmt_num($kg)) ?></b><span class="unit">kg</span></span><small>All bins, this month</small></div>
    <div class="stat plain"><span class="label">LAST PICKUP</span><span class="value"><b><?= $last ? h(fmt_day($last['pickup_collected_time'])) : '—' ?></b></span><small><?= $last ? h(fmt_time($last['pickup_collected_time']) . ' • ' . $last['bin_code']) : 'No pickups yet' ?></small></div>
  </div>
  <section class="card">
    <div class="card-head"><h2>All pickups</h2><?= seg_links($opts, $filter, 'bin', 'Filter by bin') ?></div>
    <div class="table-wrap"><table id="pickupTable">
      <thead><tr><th>PICKUP</th><th>BIN</th><th>SITE</th><th>WEIGHT</th><th>BATCH ID</th><th>DATE</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): ?>
        <tr<?= $r['batch_code'] ? ' data-href="batch.php?code=' . h(urlencode($r['batch_code'])) . '"' : '' ?>>
          <td class="code-cell"><?= h($r['pickup_code']) ?></td><td><?= h($r['bin_code']) ?></td><td><?= h($r['location_name']) ?></td>
          <td><?= h(fmt_num((float) $r['kg'])) ?> kg</td><td><?= $r['batch_code'] ? h($r['batch_code']) : '<span class="muted">Not in a batch yet</span>' ?></td><td><?= h(fmt_when($r['pickup_collected_time'])) ?></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="empty">No pickups logged yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
  </section>
<?= page_data(['page' => 'pickups', 'bins' => $bins]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
