<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All', 'pickups' => 'Pickups', 'batches' => 'Batches', 'tests' => 'Tests', 'orders' => 'Orders'];
$filter = pick_filter($opts);
$rows   = activity_list((int) $user['id'], $filter);
$week   = activity_week_counts((int) $user['id']);
$icons  = ['pickups' => 'clipboard', 'batches' => 'droplet', 'tests' => 'flask', 'orders' => 'truck'];
$title = 'My activity log'; $active = ''; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>My activity log</h1><p class="muted">Everything you have logged recently.</p></div>
    <div class="heading-actions"><a class="btn soft" href="dashboard.php">Back to dashboard</a></div>
  </div>
  <div class="op-grid side">
    <section class="card feed">
      <div class="card-head"><h2>Activity</h2><?= seg_links($opts, $filter, 'filter', 'Filter activity') ?></div>
      <?php $group = null; foreach ($rows as $a): $g = day_group($a['created_at']); if ($g !== $group): $group = $g; ?><span class="label feed-day"><?= h(strtoupper($g)) ?></span><?php endif; ?>
        <div class="row"><?= icon_box($icons[$a['kind']]) ?><span class="grow"><b><?= h($a['title']) ?></b><small><?= h($a['detail']) ?></small></span><span class="when"><?= h(fmt_time($a['created_at'])) ?></span></div>
      <?php endforeach; ?>
      <?php if (!$rows): ?><p class="empty">Nothing logged yet.</p><?php endif; ?>
    </section>
    <section class="card dark"><span class="label">THIS WEEK</span>
      <ul class="rows">
        <li><span class="row"><span class="grow">Pickups</span><span class="stage-count"><?= $week['pickups'] ?></span></span></li>
        <li><span class="row"><span class="grow">Batches created</span><span class="stage-count"><?= $week['batches'] ?></span></span></li>
        <li><span class="row"><span class="grow">Test results</span><span class="stage-count"><?= $week['tests'] ?></span></span></li>
        <li><span class="row"><span class="grow">Delivery orders</span><span class="stage-count"><?= $week['orders'] ?></span></span></li>
      </ul>
    </section>
  </div>
<?= page_data(['page' => 'activity']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
