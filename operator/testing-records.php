<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All', 'feedstock' => 'Feedstock', 'b100' => 'B100', 'blend' => 'Blend'];
$filter = pick_filter($opts);
$rows   = tests_list($filter);
$all    = tests_list();
$month  = date('Y-m-01 00:00:00');
$entered = count(array_filter($all, fn ($t) => $t['entered_at'] && $t['entered_at'] >= $month));
$pending = array_values(array_filter($all, fn ($t) => $t['outcome'] === 'pending'));
$acid    = array_values(array_filter($all, fn ($t) => $t['outcome'] === 'acid_step'));
$title = 'Testing Records'; $active = 'testing'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Testing Records</h1><p class="muted">Enter test results and link them to batches.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-export="testTable" data-file="testing-records">Export</button><button type="button" class="btn" data-op="test-new">+ New result</button></div>
  </div>
  <div class="stats three">
    <div class="stat plain"><span class="label">RESULTS ENTERED</span><span class="value"><b><?= $entered ?></b></span><small>This month</small></div>
    <div class="stat plain"><span class="label">PENDING ENTRY</span><span class="value"><b><?= count($pending) ?></b></span><small><?= $pending ? h($pending[0]['batch_code'] . ' • FFA titration') : 'Nothing waiting' ?></small></div>
    <div class="stat plain"><span class="label">NEEDS ACID PRETREATMENT</span><span class="value"><b><?= count($acid) ?></b></span><small><?= $acid ? h($acid[0]['batch_code'] . ' • FFA above 2%') : 'None' ?></small></div>
  </div>
  <section class="card">
    <div class="card-head"><h2>Test results</h2><?= seg_links($opts, $filter, 'filter', 'Filter tests') ?></div>
    <div class="table-wrap"><table id="testTable">
      <thead><tr><th>TEST</th><th>BATCH</th><th>STAGE</th><th>KEY RESULT</th><th>PASS CRITERIA</th><th>STATUS</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $t): [$key, $crit] = test_summary($t); [$lab, $cls] = TEST_OUTCOMES[$t['outcome']]; ?>
        <tr data-href="test.php?code=<?= h(urlencode($t['test_code'])) ?>"><td class="code-cell"><?= h($t['test_code']) ?></td><td><?= h($t['batch_code']) ?></td><td><?= h(TEST_STAGES[$t['stage']]) ?></td><td><?= h($key) ?></td><td><?= h($crit) ?></td><td><?= pill($lab, $cls) ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="6" class="empty">No test results yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <p class="legend">FFA up to 2% goes straight to base processing. FFA of 2–5% needs acid esterification first. FFA above 5% or water above 0.05% is quarantined.</p>
  </section>
<?= page_data(['page' => 'tests', 'batches' => array_map(fn ($b) => ['code' => $b['code'], 'stage' => $b['stage_name']], batches_list('active'))]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
