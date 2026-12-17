<?php
require_once __DIR__ . '/../includes/operator_page.php';
$opts   = ['all' => 'All', 'active' => 'Active', 'released' => 'Released'];
$filter = pick_filter($opts);
$rows   = batches_list($filter);
$pipe   = pipeline_counts();
$title = 'Batch Records'; $active = 'batches'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Batch Records</h1><p class="muted">Every batch from intake to pilot release, by Batch ID.</p></div>
    <div class="heading-actions"><button type="button" class="btn soft" data-export="batchTable" data-file="batch-records">Export list</button><button type="button" class="btn" data-op="batch-new">+ New batch</button></div>
  </div>
  <div class="op-grid side">
    <section class="card">
      <div class="card-head"><h2>All batches</h2><?= seg_links($opts, $filter, 'filter', 'Filter batches') ?></div>
      <div class="table-wrap"><table id="batchTable">
        <thead><tr><th>BATCH ID</th><th>SOURCE BINS</th><th>VOLUME</th><th>CREATED</th><th>TEST</th><th>STAGE</th></tr></thead>
        <tbody>
        <?php foreach ($rows as $b): ?>
          <tr data-href="batch.php?code=<?= h(urlencode($b['code'])) ?>">
            <td class="code-cell"><?= h($b['code']) ?></td><td><?= h($b['bins'] ? implode(', ', $b['bins']) : '—') ?></td>
            <td><?= h(fmt_num($b['liters'])) ?> L</td><td><?= h(fmt_day($b['created_at'])) ?></td><td><?= h($b['test_label']) ?></td>
            <td><?= pill($b['stage_name'], $b['released'] ? 'mint' : '') ?></td>
          </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="6" class="empty">No batches yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
      <p class="legend">The Admin gives final approval before a batch is marked Released.</p>
    </section>
    <section class="card dark">
      <span class="label">BATCH PIPELINE</span>
      <ul class="rows"><?php foreach (batch_stages() as $i => $name): ?><li><span class="row"><span class="grow"><?= h($name) ?></span><span class="stage-count"><?= (int) $pipe[$i] ?></span></span></li><?php endforeach; ?></ul>
    </section>
  </div>
<?= page_data(['page' => 'batches', 'bin_options' => bins_with_unbatched_oil()]) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
