<?php
require_once __DIR__ . '/../includes/operator_page.php';
$t = find_test((string) ($_GET['code'] ?? ''));
if (!$t) { header('Location: testing-records.php'); exit; }
$remarks = test_remarks((int) $t['test_id']);
$pass = $t['status'] === 'pass';
$item = $t['biodiesel_blend'] ? $t['test_category'] . ' ' . $t['biodiesel_blend'] : $t['test_category'];
$title = $t['test_code']; $active = 'testing'; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1><?= h($t['test_code']) ?> <?= $pass ? pill('Pass') : pill('Fail', 'bad') ?></h1><p class="muted"><?= h($item) ?> test • <?= h($t['batch_code']) ?> • Recorded <?= h(fmt_day($t['created_at'])) ?></p></div>
    <div class="heading-actions"><a class="btn soft" href="testing-records.php">Back to results</a></div>
  </div>
  <div class="op-grid side">
    <div class="stack">
      <section class="card"><h2>Result</h2>
        <div class="facts">
          <div class="fact"><span class="label">PARAMETER</span><b><?= h($t['test_parameter']) ?></b><small><?= h($item) ?></small></div>
          <div class="fact"><span class="label">RESULT</span><b><?= h(test_value($t['test_result'], $t['test_unit'])) ?></b><small>Limit: <?= h(test_limit_text($t)) ?></small></div>
          <div class="fact"><span class="label">METHOD</span><b><?= h($t['test_method']) ?></b><small>Standard: <?= h($t['test_standard']) ?></small></div>
        </div>
        <div class="result-box <?= $pass ? 'ok' : 'bad' ?>"><b><?= $pass ? 'Within the limit' : 'Outside the limit' ?></b><p><?= $pass ? 'The result meets the limit.' : 'The result does not meet the limit. Check the sample and test again, or ask the adviser.' ?></p></div>
      </section>
      <section class="card"><h2>Remarks <?= $remarks ? '<span class="muted">(' . count($remarks) . ')</span>' : '' ?></h2>
        <?php foreach ($remarks as $r): ?>
          <div class="linked"><span class="icon-box"><?= h(strtoupper(mb_substr($r['author'], 0, 1))) ?></span><span class="grow"><b><?= h($r['author']) ?> <small><?= h(ucfirst($r['role'])) ?> • <?= h(fmt_when($r['created_at'])) ?></small></b><span><?= nl2br(h($r['body'])) ?></span></span></div>
        <?php endforeach; ?>
        <?php if (!$remarks): ?><p class="empty">No remarks yet.</p><?php endif; ?>
        <form id="remarkForm" data-id="<?= (int) $t['test_id'] ?>" novalidate>
          <label>ADD A REMARK<textarea name="body" rows="3" maxlength="<?= (int) REMARK_MAX ?>" placeholder="Write a remark on this record..."></textarea></label>
          <p class="error" role="alert" hidden></p>
          <div class="actions"><button type="submit" class="btn">Post remark</button></div>
        </form>
      </section>
      <section class="card"><h2>Linked batch</h2>
        <a class="linked" href="batch.php?code=<?= h(urlencode($t['batch_code'])) ?>"><?= icon_box('flask') ?><span class="grow"><b><?= h($t['batch_code']) ?></b><small><?= h(fmt_num((float) $t['batch_liters'])) ?> L • Created <?= h(fmt_day($t['batch_created'])) ?></small></span><?= pill(batch_stages()[(int) $t['batch_stage']]) ?></a>
      </section>
    </div>
    <section class="card"><h2>Sign-off</h2>
      <ol class="progress compact">
        <li class="done"><span><b>Recorded by <?= h($t['tested_by'] ?: '—') ?></b><small><?= h(fmt_when($t['created_at'])) ?></small></span></li>
        <li class="<?= $remarks ? 'done' : '' ?>"><span><b>Adviser remarks</b><small><?= $remarks ? count($remarks) . ' remark' . (count($remarks) === 1 ? '' : 's') : 'None yet' ?></small></span></li>
        <li><span><b>Admin release</b><small>Final authority • Pending</small></span></li>
      </ol>
    </section>
  </div>
<?= page_data(['page' => 'test']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
