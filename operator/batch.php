<?php
require_once __DIR__ . '/../includes/operator_page.php';
require_once __DIR__ . '/../includes/batch_process.php';
require_once __DIR__ . '/../includes/batch_profile.php';
$batch = find_batch((string) ($_GET['code'] ?? ''));
if (!$batch) { http_response_code(404); header('Location: batch-records.php'); exit; }
$pdo = db(); $id = (int) $batch['batch_id']; $stage = (int) $batch['stage']; $last = count(batch_stages()) - 1;
$src = $pdo->prepare('SELECT b.bin_code, l.location_name FROM v_batch_source s JOIN bin b ON b.bin_id = s.bin_id JOIN location l ON l.location_id = b.location_id WHERE s.batch_id = ? ORDER BY b.bin_code');
$src->execute([$id]); $sources = $src->fetchAll();
$history = batch_stage_history($id);
$dq = $pdo->prepare('SELECT decision FROM batch_decision WHERE batch_id = ?'); $dq->execute([$id]); $decision = (string) $dq->fetchColumn();   // on_hold / rejected, set by the Admin
$p = $pdo->prepare('SELECT pr.pickup_code, bn.bin_code, bs.liters FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id JOIN bin bn ON bn.bin_id = pr.pickup_bin_id WHERE bs.batch_id = ? ORDER BY pr.pickup_collected_time, pr.pickup_id'); $p->execute([$id]); $pickups = $p->fetchAll();
$t = $pdo->prepare('SELECT t.*, ' . test_status_sql('t') . ' AS status FROM v_test_record t WHERE t.tested_batch_id = ? ORDER BY t.test_id'); $t->execute([$id]); $tests = $t->fetchAll();
$failing = count(array_filter($tests, fn ($x) => $x['status'] === 'fail'));
$d = $pdo->prepare('SELECT d.delivery_code, d.status FROM delivery_batch x JOIN delivery_order d ON d.delivery_id = x.delivery_id WHERE x.batch_id = ? ORDER BY d.delivery_id DESC'); $d->execute([$id]); $orders = $d->fetchAll();
if ($decision) { $next = 'Waiting for the Admin to clear it'; }
elseif ($stage === $last) { $next = 'Released'; }
elseif ($stage === $last - 1 && !OPERATOR_CAN_RELEASE) { $next = 'Waiting for Admin release'; }
else { $next = 'Move to ' . batch_stages()[$stage + 1]; }
$srcNames = $sources ? implode(' and ', array_column($sources, 'bin_code')) : '';
$title = $batch['batch_code']; $active = 'batches'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1><?= h($batch['batch_code']) ?> <?= pill(batch_stages()[$stage], $stage === $last ? 'mint' : '') ?><?php if ($decision): ?> <?= pill(ucwords(str_replace('_', ' ', $decision)), 'bad') ?><?php endif; ?></h1>
      <p class="muted">Created <?= h(fmt_day($batch['created_at'])) ?> • <?= h(fmt_num((float) $batch['liters'] * LITERS_TO_KG)) ?> kg of used cooking oil<?= $srcNames ? ' from ' . h($srcNames) : '' ?></p></div>
    <div class="heading-actions"><a class="btn soft" href="batch-records.php">Back to batches</a><button type="button" class="btn" data-op="test-new" data-batch="<?= h($batch['batch_code']) ?>">Add test result</button><?php if ($stage < $last): ?><button type="button" class="btn" data-op="batch-process">Record process</button><?php endif; ?></div>
  </div>
  <div class="op-grid side">
    <div class="stack">
      <section class="card"><h2>Batch progress</h2>
        <ol class="progress compact"><?php foreach (batch_stages() as $i => $name): ?><li class="<?= $i < $stage ? 'done' : ($i === $stage ? 'now' : '') ?>"><span><b><?= h($name) ?></b><?php if (isset($history[$i])): ?><small><?= h(fmt_when($history[$i]['at'])) ?><?= $history[$i]['who'] ? ' • ' . h($history[$i]['who']) : '' ?></small><?php endif; ?></span></li><?php endforeach; ?></ol>
      </section>
      <section class="card"><h2>Source bins</h2>
        <?php if ($pickups): ?><p class="legend">Made from <?= count($pickups) ?> pickup<?= count($pickups) === 1 ? '' : 's' ?>: <?= h(implode(', ', array_map(fn ($x) => $x['pickup_code'] . ' (' . fmt_trim((float) $x['liters'], 1) . ' L)', $pickups))) ?></p><?php endif; ?>
        <?php if ($sources): ?><div class="table-wrap"><table><thead><tr><th>BIN</th><th>SITE</th></tr></thead><tbody>
          <?php foreach ($sources as $s): ?><tr><td class="code-cell"><?= h($s['bin_code']) ?></td><td><?= h($s['location_name']) ?></td></tr><?php endforeach; ?>
        </tbody></table></div><?php else: ?><p class="empty">No source bins recorded for this batch.</p><?php endif; ?>
      </section>
      <?php $prof = batch_profile($batch['batch_code']); $dash = fn ($v, $u = '') => $v === null || $v === '' ? '—' : h($v . ($u ? ' ' . $u : '')); ?>
      <section class="card"><h2>Process</h2>
        <ul class="rows">
          <li><span class="row"><span class="grow">Appearance</span><b><?= $dash($prof['feedstock']['appearance']) ?></b></span></li>
          <?php foreach (['esterification' => 'Esterification', 'transesterification' => 'Transesterification'] as $k => $name): $st = $prof[$k]; ?>
            <li><span class="row"><span class="grow"><?= $name ?></span><b><?= $st === null ? 'Not recorded' : h(trim(($st['catalyst'] ?? '') . ' ' . ($st['catalyst_g'] ?? '') . ' g • ' . ($st['alcohol'] ?? '') . ' ' . ($st['alcohol_l'] ?? '') . ' L', ' •')) ?></b></span></li>
          <?php endforeach; ?>
          <li><span class="row"><span class="grow">Biodiesel / glycerol</span><b><?= $dash($prof['output']['biodiesel_kg'], 'kg') ?> / <?= $dash($prof['output']['glycerol_kg'], 'kg') ?></b></span></li>
          <li><span class="row"><span class="grow">FAME conversion</span><b><?= $prof['output']['conversion'] === null ? '—' : h($prof['output']['conversion']) . ' %' ?></b></span></li>
        </ul>
      </section>
      <section class="card"><h2>Linked records</h2>
        <?php foreach ($tests as $x): ?>
          <a class="linked" href="test.php?code=<?= h(urlencode($x['test_code'])) ?>"><?= icon_box('flask') ?><span class="grow"><b><?= h($x['test_code']) ?></b><small><?= h($x['test_parameter'] . ' • ' . test_value($x['test_result'], $x['test_unit'])) ?></small></span><?= $x['status'] === 'pass' ? pill('Pass') : pill('Fail', 'bad') ?></a>
        <?php endforeach; ?>
        <?php if (!$tests): ?><div class="linked"><?= icon_box('flask') ?><span class="grow"><b>Test records</b><small>None yet</small></span></div><?php endif; ?>
        <?php foreach ($orders as $o): ?>
          <a class="linked" href="order.php?code=<?= h(urlencode($o['delivery_code'])) ?>"><?= icon_box('truck') ?><span class="grow"><b><?= h($o['delivery_code']) ?></b><small>Delivery order</small></span><?= pill(ORDER_STATUS[$o['status']][0], ORDER_STATUS[$o['status']][1]) ?></a>
        <?php endforeach; ?>
        <?php if (!$orders): ?><div class="linked"><?= icon_box('truck') ?><span class="grow"><b>Delivery order</b><small>None yet</small></span></div><?php endif; ?>
      </section>
    </div>
    <section class="card dark">
      <span class="label">BATCH SUMMARY</span><h2><?= h(fmt_num((float) $batch['liters'] * LITERS_TO_KG)) ?> kg</h2>
      <ul class="rows">
        <li><span class="row"><span class="grow">Feedstock</span><b>Used cooking oil</b></span></li>
        <li><span class="row"><span class="grow">Stage</span><b><?= h(batch_stages()[$stage]) ?></b></span></li>
        <li><span class="row"><span class="grow">Test records</span><b><?= count($tests) ?><?= $failing ? ' • ' . $failing . ' failing' : '' ?></b></span></li>
        <li><span class="row"><span class="grow">Next step</span><b><?= h($next) ?></b></span></li>
      </ul>
      <?php if (!$decision && $stage < $last && !($stage === $last - 1 && !OPERATOR_CAN_RELEASE)): ?><button type="button" class="btn" data-op="batch-advance" data-id="<?= $id ?>" data-stage="<?= $stage ?>"><?= h($next) ?></button><?php endif; ?>
      <?php if ($stage === $last): ?><button type="button" class="btn" data-op="order-new" data-batch="<?= h($batch['batch_code']) ?>">Create order</button><?php endif; ?>
      <p class="card-note">Reactor work is done with a faculty adviser present. The Admin gives final approval before release.</p>
    </section>
  </div>
<?= page_data(['page' => 'batch', 'process' => batch_process_values($id), 'reagents' => reagent_choices(), 'locked' => $stage === $last, 'code' => $batch['batch_code'], 'batches' => array_map(fn ($b) => ['code' => $b['code'], 'stage' => $b['stage'], 'released' => $b['released']], batches_list())]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
