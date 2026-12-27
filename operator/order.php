<?php
require_once __DIR__ . '/../includes/operator_page.php';
$d = find_order((string) ($_GET['code'] ?? ''));
if (!$d) { header('Location: logistics.php?view=deliveries'); exit; }
$st = $d['status']; [$lab, $cls] = ORDER_STATUS[$st];
$btn = ['scheduled' => 'Mark in transit', 'in_transit' => 'Record recipient confirmation'][$st] ?? null;
$batches = order_batches((int) $d['delivery_id']); $batch = $batches[0] ?? null;
$title = $d['delivery_code']; $active = 'logistics'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1><?= h($d['delivery_code']) ?> <?= pill($lab, $cls) ?></h1><p class="muted"><?= h($d['route']) ?></p></div>
    <div class="heading-actions"><a class="btn soft" href="logistics.php?view=deliveries">Back to orders</a>
      <?php if ($btn): ?><button type="button" class="btn" data-op="order-advance" data-id="<?= (int) $d['delivery_id'] ?>" data-status="<?= h($st) ?>"><?= h($btn) ?></button>
      <?php elseif (count($batches) === 1): ?><a class="btn" href="batch.php?code=<?= h(urlencode($batch['batch_code'])) ?>">View batch</a><?php endif; ?></div>
  </div>
  <div class="op-grid side">
    <div class="stack">
      <section class="card"><h2>Delivery progress</h2>
        <ol class="progress compact">
          <li class="done"><span><b>Scheduled</b><small><?= h(date('M j, Y', strtotime($d['scheduled_date']))) ?> • Created by <?= h(ucfirst((string) $d['creator_role'])) ?> <?= h(fmt_when($d['created_at'])) ?></small></span></li>
          <li class="<?= $st === 'in_transit' ? 'now' : ($st === 'delivered' ? 'done' : '') ?>"><span><b>In transit</b><small><?= $d['in_transit_at'] ? h('Left the hub • ' . fmt_when($d['in_transit_at'])) : 'Update when the batch leaves the hub' ?></small></span></li>
          <li class="<?= $st === 'delivered' ? 'done' : '' ?>"><span><b>Recipient confirmed</b><small><?= $d['delivered_at'] ? h('Confirmed by the recipient • ' . fmt_when($d['delivered_at'])) : 'The recipient confirms the delivery' ?></small></span></li>
        </ol>
      </section>
      <?php if ($batches): ?><section class="card"><h2><?= count($batches) > 1 ? 'Linked batches' : 'Linked batch' ?></h2>
        <?php foreach ($batches as $x): ?><a class="linked" href="batch.php?code=<?= h(urlencode($x['batch_code'])) ?>"><?= icon_box('flask') ?><span class="grow"><b><?= h($x['batch_code']) ?></b><small><?= h(fmt_num((float) $x['liters'])) ?> L on this order</small></span><?= pill(batch_stages()[(int) $x['stage']], 'mint') ?></a><?php endforeach; ?></section><?php endif; ?>
    </div>
    <section class="card"><h2>Order details</h2>
      <dl class="summary">
        <div><dt><?= count($batches) > 1 ? 'Batches' : 'Batch' ?></dt><dd><?= h($d['ref']) ?></dd></div>
        <div><dt>Recipient</dt><dd><?= h($d['destination']) ?></dd></div>
        <div><dt>Volume</dt><dd><?= h(fmt_num((float) $d['liters'])) ?> L</dd></div>
        <div><dt>Date</dt><dd><?= h(date('M j, Y', strtotime($d['scheduled_date']))) ?></dd></div>
      </dl>
      <?php if ($st === 'delivered'): ?><p class="card-note"><?= h($d['delivery_code']) ?> delivered. The recipient confirmed the delivery.</p><?php endif; ?>
    </section>
  </div>
<?= page_data(['page' => 'order']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
