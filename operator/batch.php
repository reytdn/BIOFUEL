<?php
require_once __DIR__ . '/../includes/operator_page.php';
$batch = find_batch((string) ($_GET['code'] ?? ''));
if (!$batch) { http_response_code(404); header('Location: batch-records.php'); exit; }
$pdo = db(); $id = (int) $batch['batch_id']; $stage = (int) $batch['stage']; $last = count(batch_stages()) - 1;
$src = $pdo->prepare('SELECT b.bin_code, l.location_name, s.liters FROM v_batch_source s JOIN bin b ON b.bin_id = s.bin_id JOIN location l ON l.location_id = b.location_id WHERE s.batch_id = ? ORDER BY b.bin_code');
$src->execute([$id]); $sources = $src->fetchAll();
$history = batch_stage_history($id);
$p = $pdo->prepare('SELECT pr.pickup_code, bn.bin_code, bp.liters FROM batch_pickup bp JOIN pickup_request pr ON pr.pickup_id = bp.pickup_id JOIN bin bn ON bn.bin_id = pr.pickup_bin_id WHERE bp.batch_id = ? ORDER BY pr.pickup_collected_time, pr.pickup_id'); $p->execute([$id]); $pickups = $p->fetchAll();
$t = $pdo->prepare('SELECT * FROM v_test_detail WHERE batch_id = ? ORDER BY test_id'); $t->execute([$id]); $tests = $t->fetchAll();
$d = $pdo->prepare('SELECT d.delivery_code, d.status, d.order_type FROM delivery_batch x JOIN delivery_order d ON d.delivery_id = x.delivery_id WHERE x.batch_id = ? ORDER BY d.delivery_id DESC'); $d->execute([$id]); $orders = $d->fetchAll();
$f = $pdo->prepare('SELECT ffa_pct FROM v_batch_ffa WHERE batch_id = ?'); $f->execute([$id]); $ffa = $f->fetchColumn(); $ffa = $ffa === false ? null : (float) $ffa;
$needsFfa = $stage === FFA_STAGE && $ffa === null;
if ($needsFfa) { $next = 'Enter FFA result'; }
elseif ($stage === $last) { $next = 'Released'; }
elseif ($stage === $last - 1 && !OPERATOR_CAN_RELEASE) { $next = 'Waiting for Admin release'; }
else { $next = 'Move to ' . batch_stages()[$stage + 1]; }
$srcNames = $sources ? implode(' and ', array_column($sources, 'bin_code')) : '';
$title = $batch['batch_code']; $active = 'batches'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1><?= h($batch['batch_code']) ?> <?= pill(batch_stages()[$stage], $stage === $last ? 'mint' : '') ?></h1>
      <p class="muted">Created <?= h(fmt_day($batch['created_at'])) ?> • <?= h(fmt_num((float) $batch['liters'])) ?> L of used cooking oil<?= $srcNames ? ' from ' . h($srcNames) : '' ?></p></div>
    <div class="heading-actions"><a class="btn soft" href="batch-records.php">Back to batches</a><button type="button" class="btn" data-op="test-new" data-batch="<?= h($batch['batch_code']) ?>">Add test result</button></div>
  </div>
  <div class="op-grid side">
    <div class="stack">
      <section class="card"><h2>Batch progress</h2>
        <ol class="progress compact"><?php foreach (batch_stages() as $i => $name): ?><li class="<?= $i < $stage ? 'done' : ($i === $stage ? 'now' : '') ?>"><span><b><?= h($name) ?></b><?php if (isset($history[$i])): ?><small><?= h(fmt_when($history[$i]['at'])) ?><?= $history[$i]['who'] ? ' • ' . h($history[$i]['who']) : '' ?></small><?php endif; ?></span></li><?php endforeach; ?></ol>
      </section>
      <section class="card"><h2>Source bins</h2>
        <?php if ($pickups): ?><p class="legend">Made from <?= count($pickups) ?> pickup<?= count($pickups) === 1 ? '' : 's' ?>: <?= h(implode(', ', array_map(fn ($x) => $x['pickup_code'] . ' (' . fmt_trim((float) $x['liters'], 1) . ' L)', $pickups))) ?></p><?php endif; ?>
        <?php if ($sources): ?><div class="table-wrap"><table><thead><tr><th>BIN</th><th>SITE</th><th>VOLUME</th></tr></thead><tbody>
          <?php foreach ($sources as $s): ?><tr><td class="code-cell"><?= h($s['bin_code']) ?></td><td><?= h($s['location_name']) ?></td><td><?= h(fmt_num((float) $s['liters'])) ?> L</td></tr><?php endforeach; ?>
        </tbody></table></div><?php else: ?><p class="empty">No source bins recorded for this batch.</p><?php endif; ?>
      </section>
      <section class="card"><h2>Linked records</h2>
        <?php foreach ($tests as $x): [$lab] = TEST_OUTCOMES[$x['outcome']]; ?>
          <a class="linked" href="test.php?code=<?= h(urlencode($x['test_code'])) ?>"><?= icon_box('flask') ?><span class="grow"><b><?= h($x['test_code']) ?></b><small><?= $x['outcome'] === 'pending' ? 'FFA titration not entered yet' : h(TEST_STAGES[$x['stage']] . ' • ' . test_summary($x)[0]) ?></small></span><?= pill($lab, TEST_OUTCOMES[$x['outcome']][1]) ?></a>
        <?php endforeach; ?>
        <?php foreach ($orders as $o): ?>
          <a class="linked" href="order.php?code=<?= h(urlencode($o['delivery_code'])) ?>"><?= icon_box('truck') ?><span class="grow"><b><?= h($o['delivery_code']) ?></b><small>Delivery order</small></span><?= pill(ORDER_STATUS[$o['status']][0], ORDER_STATUS[$o['status']][1]) ?></a>
        <?php endforeach; ?>
        <?php if (!$orders): ?><div class="linked"><?= icon_box('truck') ?><span class="grow"><b>Delivery order</b><small>None yet</small></span></div><?php endif; ?>
      </section>
    </div>
    <section class="card dark">
      <span class="label">BATCH SUMMARY</span><h2><?= h(fmt_num((float) $batch['liters'])) ?> L</h2>
      <ul class="rows">
        <li><span class="row"><span class="grow">Feedstock</span><b>Used cooking oil</b></span></li>
        <li><span class="row"><span class="grow">Stage</span><b><?= h(batch_stages()[$stage]) ?></b></span></li>
        <li><span class="row"><span class="grow">FFA result</span><b><?= $ffa === null ? 'Not entered' : h(fmt_trim($ffa)) . '%' ?></b></span></li>
        <li><span class="row"><span class="grow">Next step</span><b><?= h($next) ?></b></span></li>
      </ul>
      <?php if ($needsFfa): ?><button type="button" class="btn" data-op="test-new" data-batch="<?= h($batch['batch_code']) ?>" data-stage="feedstock">Enter result</button>
      <?php elseif ($stage < $last && !($stage === $last - 1 && !OPERATOR_CAN_RELEASE)): ?><button type="button" class="btn" data-op="batch-advance" data-id="<?= $id ?>" data-stage="<?= $stage ?>"><?= h($next) ?></button><?php endif; ?>
      <?php if ($stage === $last): ?><button type="button" class="btn" data-op="order-new" data-batch="<?= h($batch['batch_code']) ?>">Create order</button><?php endif; ?>
      <p class="card-note">Reactor work is done with a faculty adviser present. The Admin gives final approval before release.</p>
    </section>
  </div>
<?= page_data(['page' => 'batch', 'batches' => array_map(fn ($b) => ['code' => $b['code'], 'stage' => $b['stage'], 'released' => $b['released']], batches_list())]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
