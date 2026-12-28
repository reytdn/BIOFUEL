<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All'] + array_combine(TEST_CATEGORIES, TEST_CATEGORIES);
$filter = pick_filter($opts);
$rows   = tests_list($filter === 'all' ? '' : $filter);
$all    = tests_list();
$month  = date('Y-m-01 00:00:00');
$entered = count(array_filter($all, fn ($t) => $t['created_at'] >= $month));
$failing = failing_tests();
$remarks = array_sum(array_column($all, 'remark_count'));
$title = 'Testing Records'; $active = 'testing'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Testing Records</h1><p class="muted">Record lab results and link them to batches. Advisers can leave remarks on them.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-export="testTable" data-file="testing-records">Export</button><button type="button" class="btn" data-op="test-new">+ New result</button></div>
  </div>
  <div class="stats three">
    <div class="stat plain"><span class="label">RESULTS RECORDED</span><span class="value"><b><?= $entered ?></b></span><small>This month</small></div>
    <div class="stat plain"><span class="label">OUTSIDE LIMIT</span><span class="value"><b><?= count($failing) ?></b></span><small><?= $failing ? h($failing[0]['test_parameter'] . ' • ' . $failing[0]['batch_code']) : 'Nothing failing' ?></small></div>
    <div class="stat plain"><span class="label">ADVISER AND TEAM REMARKS</span><span class="value"><b><?= (int) $remarks ?></b></span><small>On all records</small></div>
  </div>
  <section class="card">
    <div class="card-head"><h2>Test results</h2><?= seg_links($opts, $filter, 'filter', 'Filter tests') ?></div>
    <div class="table-wrap"><table id="testTable">
      <thead><tr><th>RECORD</th><th>BATCH</th><th>TESTED ITEM</th><th>PARAMETER</th><th>RESULT</th><th>LIMIT</th><th>STATUS</th><th>REMARKS</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $t): ?>
        <tr data-href="test.php?code=<?= h(urlencode($t['test_code'])) ?>"><td class="code-cell"><?= h($t['test_code']) ?></td><td><?= h($t['batch_code']) ?></td>
          <td><?= h($t['biodiesel_blend'] ? $t['test_category'] . ' ' . $t['biodiesel_blend'] : $t['test_category']) ?></td><td><?= h($t['test_parameter']) ?></td>
          <td><?= h(test_value($t['test_result'], $t['test_unit'])) ?></td><td><?= h(test_limit_text($t)) ?></td>
          <td><?= $t['status'] === 'pass' ? pill('Pass') : pill('Fail', 'bad') ?></td><td><?= (int) $t['remark_count'] ?: '—' ?></td></tr>
      <?php endforeach; ?>
      <?php if (!$rows): ?><tr><td colspan="8" class="empty">No test results yet.</td></tr><?php endif; ?>
      </tbody>
    </table></div>
    <p class="legend">Pass or fail is worked out from the result and its limit, so a corrected value updates the status by itself.</p>
  </section>
<?= page_data(['page' => 'tests', 'batches' => array_map(fn ($b) => ['code' => $b['code']], batches_list())]) ?>
<?php $scripts = array_merge($scripts ?? [], ['ops-map.js']); require __DIR__ . '/../includes/portal_bottom.php'; ?>
