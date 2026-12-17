<?php
require_once __DIR__ . '/../includes/operator_page.php';
$t = find_test((string) ($_GET['code'] ?? ''));
if (!$t) { header('Location: testing-records.php'); exit; }
$scr = screen_test($t); [$lab, $cls] = TEST_OUTCOMES[$t['outcome']];
$boxClass = ['pass' => 'ok', 'pending' => 'wait', 'quarantine' => 'bad', 'fail' => 'bad'][$t['outcome']] ?? '';
$visual = $t['visual'] ? ucfirst($t['visual']) : '—';
$stageName = TEST_STAGES[$t['stage']];
$entered = $t['entered_at'] ? 'Entered ' . fmt_day($t['entered_at']) : 'Not entered yet';
$title = $t['test_code']; $active = 'testing'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1><?= h($t['test_code']) ?> <?= pill($lab, $cls) ?></h1><p class="muted"><?= h($stageName) ?> test • <?= h($t['batch_code']) ?> • <?= h($entered) ?></p></div>
    <div class="heading-actions"><a class="btn soft" href="testing-records.php">Back to results</a>
      <?php if ($t['outcome'] === 'pending'): ?><button type="button" class="btn" data-op="test-new" data-batch="<?= h($t['batch_code']) ?>" data-stage="feedstock">Enter result</button>
      <?php elseif ($t['review_requested_at']): ?><span class="btn soft" aria-disabled="true">Review requested</span>
      <?php else: ?><button type="button" class="btn" data-op="test-review" data-id="<?= (int) $t['test_id'] ?>">Request technical review</button><?php endif; ?></div>
  </div>
  <div class="op-grid side">
    <div class="stack">
      <section class="card"><h2>Results</h2>
        <div class="facts">
        <?php if ($t['stage'] === 'feedstock'): ?>
          <div class="fact"><span class="label">FFA</span><b><?= $t['ffa_pct'] === null ? '—' : h(fmt_trim((float) $t['ffa_pct'])) . '%' ?></b><small>Limit: 2% or less</small></div>
          <div class="fact"><span class="label">ACID VALUE</span><b><?= $t['acid_value'] === null ? '—' : h(fmt_trim((float) $t['acid_value'])) ?></b><small>mg KOH/g • limit 4 or less</small></div>
          <div class="fact"><span class="label">WATER CONTENT</span><b><?= $t['water_pct'] === null ? '—' : h(fmt_trim((float) $t['water_pct'], 3)) . '%' ?></b><small>Limit: 0.05% or less</small></div>
          <div class="fact"><span class="label">VISUAL CHECK</span><b><?= h($visual) ?></b><small>Color, odor, clarity</small></div>
        <?php elseif ($t['stage'] === 'b100'): ?>
          <div class="fact"><span class="label">VISCOSITY</span><b><?= h(fmt_trim((float) $t['viscosity'])) ?></b><small>mm²/s • limit 1.9–6.0</small></div>
          <div class="fact"><span class="label">FLASH POINT</span><b><?= h(fmt_trim((float) $t['flash_point'], 1)) ?> °C</b><small>Limit: 101 °C or more</small></div>
        <?php else: ?>
          <div class="fact"><span class="label">TARGET</span><b>B<?= (int) $t['blend_target'] ?></b><small>Biodiesel share</small></div>
          <div class="fact"><span class="label">MEASURED RATIO</span><b><?= h(fmt_trim((float) $t['blend_ratio'])) ?>%</b><small>Within ±2 points</small></div>
        <?php endif; ?>
        </div>
        <div class="result-box <?= $boxClass ?>"><b><?= h($scr['title']) ?></b><p><?= h($scr['text']) ?></p></div>
        <?php if ($t['notes']): ?><p class="muted">Notes: <?= h($t['notes']) ?></p><?php endif; ?>
      </section>
      <section class="card"><h2>Linked batch</h2>
        <a class="linked" href="batch.php?code=<?= h(urlencode($t['batch_code'])) ?>"><?= icon_box('flask') ?><span class="grow"><b><?= h($t['batch_code']) ?></b><small><?= h(fmt_num((float) $t['batch_liters'])) ?> L • Created <?= h(fmt_day($t['batch_created'])) ?></small></span><?= pill(batch_stages()[(int) $t['batch_stage']]) ?></a>
      </section>
    </div>
    <section class="card"><h2>Sign-off</h2>
      <ol class="progress compact">
        <li class="<?= $t['entered_at'] ? 'done' : '' ?>"><span><b>Entered by <?= h($t['first_name'] ? $t['first_name'] . ' ' . $t['last_name'] : '—') ?></b><small><?= h($t['entered_at'] ? fmt_when($t['entered_at']) : 'Waiting') ?></small></span></li>
        <li><span><b>Adviser remarks</b><small><?= $t['review_requested_at'] ? 'Review requested ' . h(fmt_when($t['review_requested_at'])) : 'Waiting' ?></small></span></li>
        <li><span><b>Admin release</b><small>Final authority • Pending</small></span></li>
      </ol>
    </section>
  </div>
<?= page_data(['page' => 'test']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
