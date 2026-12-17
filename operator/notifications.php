<?php
require_once __DIR__ . '/../includes/operator_page.php';
sync_bin_alerts();
$opts   = ['all' => 'All', 'bins' => 'Bins', 'batches' => 'Batches', 'tests' => 'Tests', 'deliveries' => 'Deliveries'];
$filter = pick_filter($opts);
$rows   = team_notifications((int) $user['id'], $filter);
$icons  = ['bins' => 'clipboard', 'batches' => 'droplet', 'tests' => 'flask', 'deliveries' => 'truck'];
$title = 'Notifications'; $active = ''; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Notifications</h1><p class="muted">Alerts about bins, batches, tests and deliveries.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-op="read-all">Mark all as read</button></div>
  </div>
  <section class="card feed">
    <div class="card-head"><h2>Inbox</h2><?= seg_links($opts, $filter, 'filter', 'Filter notifications') ?></div>
    <?php $group = null; foreach ($rows as $n): $g = day_group($n['created_at']); if ($g !== $group): $group = $g; ?><span class="label feed-day"><?= h(strtoupper($g)) ?></span><?php endif; ?>
      <button type="button" class="row <?= $n['is_read'] ? '' : 'unread' ?>" data-op="read" data-id="<?= (int) $n['notification_id'] ?>">
        <?= icon_box($icons[$n['kind']]) ?><span class="grow"><b class="title"><?= h($n['title']) ?></b><small><?= h($n['body']) ?></small></span><span class="when"><?= h(fmt_time($n['created_at'])) ?></span><?= $n['is_read'] ? '' : '<span class="dot" aria-label="Unread"></span>' ?>
      </button>
    <?php endforeach; ?>
    <?php if (!$rows): ?><p class="empty">Nothing here yet.</p><?php endif; ?>
  </section>
<?= page_data(['page' => 'notifications']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
