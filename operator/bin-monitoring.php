<?php
require_once __DIR__ . '/../includes/operator_page.php';
$bins   = bins_overview();
$filter = pick_filter(['all' => 'All', 'needs' => 'Needs pickup', 'offline' => 'Offline']);
$code   = $_GET['bin'] ?? ($bins[0]['code'] ?? '');
$sel    = null;
foreach ($bins as $b) { if ($b['code'] === $code) { $sel = $b; } }
$sel ??= $bins[0] ?? null;
$shown  = array_values(array_filter($bins, fn ($b) => $filter === 'all' || ($filter === 'needs' && $b['health'] === 'near_capacity') || ($filter === 'offline' && in_array($b['health'], ['offline', 'maintenance'], true))));
$statuses = ['active' => 'Active', 'full' => 'Full', 'maintenance' => 'Maintenance', 'offline' => 'Offline'];
$current  = $sel ? ($sel['status'] === 'maintenance' ? 'maintenance' : ($sel['status'] === 'offline' ? 'offline' : ($sel['marked_full'] ? 'full' : 'active'))) : 'active';
$series   = $sel ? bin_today_series($sel['bin_id']) : [];

$title = 'Bin Monitoring'; $active = 'bins'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Bin Monitoring</h1><p class="muted">Log pickups and keep every SmartBin status up to date.</p></div>
    <div class="heading-actions"><a class="btn soft" href="pickup-history.php">Pickup history</a><button type="button" class="btn soft" data-op="pickup-request" data-bin="<?= h($sel['code'] ?? '') ?>">Request pickup</button><button type="button" class="btn" data-op="pickup" data-bin="<?= h($sel['code'] ?? '') ?>">Log pickup</button></div>
  </div>

<?php if ($sel): ?>
  <div class="stats four">
    <div class="stat plain"><span class="label">UCO WEIGHT</span><span class="value"><b><?= h(fmt_num($sel['weight_kg'])) ?></b><span class="unit">kg</span></span><small><?= h($sel['code']) ?> • of <?= h(fmt_trim($sel['capacity_kg'], 1)) ?> kg</small></div>
    <div class="stat plain"><span class="label">FILL LEVEL</span><span class="value"><b><?= (int) $sel['fill_pct'] ?>%</b></span><small>~<?= h(fmt_num($sel['left_kg'])) ?> kg left</small></div>
    <div class="stat plain"><span class="label">TEMPERATURE</span><span class="value"><b><?= h(fmt_num($sel['temp_c'])) ?>°C</b></span><small><?= $sel['temp_c'] > 35 ? 'High' : 'Normal' ?></small></div>
    <div class="stat plain"><span class="label">WATER CONTENT</span><span class="value"><b><?= h(fmt_num($sel['water_pct'], 2)) ?>%</b></span><small><?= $sel['water_pct'] > 3 ? 'Above the usual range' : 'Within the usual range' ?></small></div>
  </div>
<?php endif; ?>

  <div class="op-grid side">
    <section class="card">
      <div class="card-head"><h2>All SmartBins</h2><?= seg_links(['all' => 'All', 'needs' => 'Needs pickup', 'offline' => 'Offline'], $filter, 'filter', 'Filter bins') ?></div>
      <div class="table-wrap"><table>
        <thead><tr><th>BIN</th><th>SITE</th><th>WEIGHT</th><th>FILL</th><th>STATUS</th></tr></thead>
        <tbody>
        <?php foreach ($shown as $b): ?>
          <tr data-href="?<?= h(http_build_query(['bin' => $b['code']] + ($filter === 'all' ? [] : ['filter' => $filter]))) ?>" class="<?= $sel && $b['code'] === $sel['code'] ? 'is-selected' : '' ?>">
            <td class="code-cell"><?= h($b['code']) ?></td><td><?= h($b['location']) ?></td><td><?= h(fmt_num($b['weight_kg'])) ?> kg</td>
            <td><span class="meter"><progress max="100" value="<?= (int) $b['fill_pct'] ?>" class="<?= $b['health'] === 'near_capacity' ? 'warn' : '' ?>"></progress><b><?= (int) $b['fill_pct'] ?>%</b></span></td>
            <td><?= pill($b['health_label'], pill_class_for_health($b['health'])) ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$shown): ?><tr><td colspan="5" class="empty">No bins match this filter.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </section>

    <div class="stack">
      <section class="card">
        <h2><?= h($sel['code'] ?? 'Bin') ?> weight today</h2>
        <div id="binChart" class="mini-chart-wrap"></div>
      </section>
      <?php if ($sel): ?>
      <section class="card">
        <h2>Update bin status</h2>
        <p class="muted"><?= h($sel['code']) ?> • <?= h($sel['location']) ?></p>
        <div class="seg" id="statusSeg" role="group" aria-label="Bin status">
          <?php foreach ($statuses as $k => $label): ?><button type="button" data-op="bin-status" data-bin="<?= h($sel['code']) ?>" data-status="<?= h($k) ?>" aria-selected="<?= $k === $current ? 'true' : 'false' ?>"><?= h($label) ?></button><?php endforeach; ?>
        </div>
        <p class="card-note">Active and Full put the bin back in service. Maintenance and Offline stop donors from scanning it.</p>
      </section>
      <?php endif; ?>
    </div>
  </div>
<?= page_data(['page' => 'bins', 'bins' => $bins, 'open_bins' => open_pickup_bins(), 'selected' => $sel['code'] ?? null, 'series' => $series]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
