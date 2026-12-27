<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/batch_profile.php';
$adviser = require_role_page('adviser');

$shellTitle  = 'Batch Report';
$shellActive = 'reports';

$codes = [];
$batch = '';
$initial = null;
try {
    $codes = batch_codes();
    $want  = (string) ($_GET['batch'] ?? '');
    $batch = in_array($want, $codes, true) ? $want : ($codes[0] ?? '');
    if ($batch !== '') {
        $initial = batch_report($batch, [], '', 0, '', $adviser['id']);
    }
} catch (Throwable $e) {
    error_log('[BioLoop] ' . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reports - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-testing.css">
  <link rel="stylesheet" href="../assets/css/adviser-batches.css">
  <link rel="stylesheet" href="../assets/css/adviser-report.css">
</head>
<body>
<?php require __DIR__ . '/../includes/adviser_shell.php'; ?>

<main class="adv">

  <div class="adv-head">
    <div class="title-row">
      <h1>Batch Report</h1>
      <span class="chip-ro"><svg class="ic"><use href="#i-lock"/></svg>Read-Only</span>
    </div>
    <div class="rp-pick">
      <label for="batchPick">Batch</label>
      <select class="select" id="batchPick"<?= $codes ? '' : ' disabled' ?>>
        <?php foreach ($codes as $c): ?><option value="<?= h($c) ?>"<?= $c === $batch ? ' selected' : '' ?>><?= h($c) ?></option><?php endforeach; ?>
      </select>
      <a class="btn-outline" href="batch-history.php<?= $batch !== '' ? '?batch=' . h(rawurlencode($batch)) : '' ?>" id="toHistory">View in history</a>
    </div>
  </div>

  <p class="banner" id="banner" role="alert" hidden></p>

<?php if ($batch === ''): ?>
  <section class="card rp-empty"><p>No batches yet. A batch appears here once an operator creates one.</p></section>
<?php else: ?>
  <div class="rp-grid">
    <div class="rp-main">
      <section class="card rp-head" aria-label="Batch profile">
        <div class="rp-title"><span class="d-code" id="rpCode"></span><span id="rpStatus"></span></div>
        <div class="profile rp-profile" id="rpProfile"></div>
      </section>

      <section class="card rp-tests" aria-label="Batch test records">
        <div class="card-head rp-tests-head">
          <h2>Batch Test Records <span class="chips" id="rpChips"></span></h2>
          <div class="filter-wrap">
            <button class="filter-btn" type="button" id="filterBtn" aria-haspopup="dialog" aria-expanded="false" aria-label="Filter test records"><svg class="ic"><use href="#i-filter"/></svg><span class="applied" id="filterN" hidden></span></button>
            <form class="filter-pop" id="filterPop" hidden onsubmit="return false">
              <p class="fp-title">Filter</p>
              <fieldset class="fp-cats"><legend>Category</legend>
                <?php foreach (TEST_CATEGORIES as $c): ?><label><input type="checkbox" name="cat" value="<?= h($c) ?>"> <?= h($c) ?></label><?php endforeach; ?>
              </fieldset>
              <div class="fp-row">
                <label>Status<select class="select" id="fStatus"><option value="">Any</option><option value="pass">Pass</option><option value="fail">Fail</option></select></label>
                <label>Date tested<select class="select" id="fDays"><option value="0">All time</option><option value="7">Last 7 days</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option></select></label>
                <label>Remarks<select class="select" id="fRemarks"><option value="">Any</option><option value="with">With remarks</option><option value="without">Without</option></select></label>
              </div>
              <div class="fp-actions"><button class="btn-outline" type="button" id="fpClear">Clear</button><button class="btn-primary" type="button" id="fpApply">Apply</button></div>
            </form>
          </div>
        </div>
        <div class="table-wrap">
          <table class="rec-table rp-table">
            <thead><tr><th>Parameter</th><th>Method</th><th>Standard</th><th>Result</th><th>Limit</th><th>Status</th><th>Date Tested</th><th>Remarks</th></tr></thead>
            <tbody id="rpRows"><tr class="empty-row"><td colspan="8">Loading…</td></tr></tbody>
          </table>
        </div>
        <p class="rp-note">Shows the latest result of each test. A retest replaces the attempt before it.</p>
      </section>
    </div>

    <aside class="card rp-remarks" aria-label="Remarks">
      <h2>Remarks</h2>
      <div class="thread-wrap"><ul class="thread" id="rpThread"></ul></div>
      <form class="composer" id="composer">
        <label for="remarkTest">Remark on</label>
        <select class="select" id="remarkTest"></select>
        <textarea id="remarkText" maxlength="<?= (int) REMARK_MAX ?>" rows="3" placeholder="Write a remark on this test…"></textarea>
        <div class="composer-foot">
          <span class="count" id="remarkCount">0 / <?= (int) REMARK_MAX ?></span>
          <span class="foot-btns"><button class="btn-outline" type="button" id="remarkClear">Clear</button><button class="btn-primary" type="submit" id="remarkPost" disabled>Post</button></span>
        </div>
        <p class="composer-err" id="remarkErr" role="alert" hidden></p>
      </form>
    </aside>
  </div>
<?php endif; ?>
</main>

<script>window.REPORT_BATCH = <?= json_encode($batch) ?>; window.REPORT_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/adviser-profile.js"></script>
<script src="../assets/js/adviser-report.js"></script>
</body>
</html>
