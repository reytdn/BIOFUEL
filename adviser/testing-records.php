<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/testing.php';
$adviser = require_role_page('adviser');   // not signed in -> adviser login; signed in as another role -> their own home

$shellTitle  = 'Testing Records';
$shellActive = 'testing-records';

// First paint comes from the same function as the polled endpoint, so the page is never blank while it loads.
try {
    $initial = testing_records('', 30, '', '', 1, $adviser['id']);
} catch (Throwable $e) {
    error_log('[BioLoop] ' . $e->getMessage());
    $initial = null;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Testing Records - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-testing.css">
</head>
<body>
<?php require __DIR__ . '/../includes/adviser_shell.php'; ?>

<main class="adv">

  <div class="adv-head">
    <div class="title-row">
      <h1>Testing Records</h1>
      <span class="chip-ro"><svg class="ic"><use href="#i-lock"/></svg>Read-Only</span>
    </div>
    <div class="date-chip" title="Today">
      <span class="date-day" id="dateDay"></span>
      <span id="dateText"></span>
    </div>
  </div>

  <p class="banner" id="banner" role="alert" hidden></p>

  <div class="tr-grid">

    <section class="card list-pane" aria-label="Testing records">
      <form class="filters" id="filters" onsubmit="return false" role="search">
        <div class="field grow">
          <label for="fQ">Batch ID</label>
          <div class="search">
            <input class="input" id="fQ" type="search" maxlength="30" autocomplete="off" placeholder="e.g. UCO-26-0007">
            <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
          </div>
        </div>
        <div class="field">
          <label for="fDays">Date Range</label>
          <select class="select" id="fDays">
            <option value="7">Last 7 Days</option>
            <option value="30" selected>Last 30 Days</option>
            <option value="90">Last 90 Days</option>
            <option value="365">Last 12 Months</option>
            <option value="0">All Time</option>
          </select>
        </div>
        <div class="field">
          <label for="fCat">Category</label>
          <select class="select" id="fCat">
            <option value="">All Tests</option>
            <?php foreach (TEST_CATEGORIES as $c): ?><option value="<?= h($c) ?>"><?= h($c) ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="fStatus">Status</label>
          <select class="select" id="fStatus">
            <option value="">All</option>
            <option value="pass">Pass</option>
            <option value="fail">Fail</option>
          </select>
        </div>
      </form>

      <div class="table-wrap">
        <table class="rec-table">
          <thead>
            <tr><th>Record</th><th>Batch</th><th>Tested Item</th><th>Parameter</th><th>Result</th><th>Status</th><th>Date</th><th>Remarks</th></tr>
          </thead>
          <tbody id="recRows">
            <tr class="empty-row"><td colspan="8">No testing records match these filters.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="pager">
        <p id="showing">No records</p>
        <div class="pager-btns">
          <button class="btn-outline" type="button" id="prevBtn" disabled>&lsaquo; Previous</button>
          <button class="btn-outline" type="button" id="nextBtn" disabled>Next &rsaquo;</button>
        </div>
      </div>
    </section>

    <aside class="card detail" id="detail" aria-live="polite" aria-label="Record details">
      <div id="detailBody"><p class="detail-empty">Select a record to see its details.</p></div>
      <form class="composer" id="composer" hidden>
        <label for="remarkText">Add a remark</label>
        <textarea id="remarkText" maxlength="<?= (int) REMARK_MAX ?>" rows="3" placeholder="Write a remark on this record..."></textarea>
        <div class="composer-foot">
          <span class="count" id="remarkCount">0 / <?= (int) REMARK_MAX ?></span>
          <button class="btn-primary" type="submit" id="remarkPost" disabled>Post</button>
        </div>
        <p class="composer-err" id="remarkErr" role="alert" hidden></p>
      </form>
    </aside>

  </div>
</main>

<script>window.TESTING_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/adviser-testing.js"></script>
<script src="../assets/js/ops-map.js"></script>
</body>
</html>
