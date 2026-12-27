<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/adviser.php';
$adviser = require_role_page('adviser');   // not signed in -> adviser login; signed in as another role -> their own home

$shellTitle  = 'Dashboard';
$shellActive = 'dashboard';

// First paint comes from the same function as the polled endpoint, so the page is never blank while it loads.
try {
    $initial = adviser_dashboard('category', 30, $adviser['id']);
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
  <title>Dashboard - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-dashboard.css">
</head>
<body>
<?php require __DIR__ . '/../includes/adviser_shell.php'; ?>

<main class="adv">

  <div class="adv-head">
    <h1 id="greeting" data-name="<?= h($adviser['first_name']) ?>">Welcome, <?= h($adviser['first_name']) ?>!</h1>
    <div class="date-chip" title="Today">
      <span class="date-day" id="dateDay"></span>
      <span id="dateText"></span>
    </div>
  </div>

  <p class="banner" id="banner" role="alert" hidden></p>

  <div class="adv-grid">

    <!-- Left: totals and batches waiting for review -->
    <div class="adv-col">
      <div class="stat-row">
        <div class="stat"><span class="stat-label">Test Records</span><strong class="stat-value mono" id="sRecords">0</strong></div>
        <div class="stat"><span class="stat-label">Passed Tests</span><strong class="stat-value mono" id="sPassed">0</strong></div>
        <div class="stat"><span class="stat-label">Failed Tests</span><strong class="stat-value mono" id="sFailed">0</strong></div>
        <div class="stat-actions">
          <a class="btn-dark" href="testing-records.php">See Test Records</a>
          <button class="btn-dark" type="button" data-todo>See Batch History</button>
        </div>
      </div>

      <section class="card batch-card" aria-labelledby="batchTitle">
        <div class="card-head">
          <h2 id="batchTitle">Batch review overview</h2>
          <button class="filter-btn" type="button" aria-label="Filter batches" data-todo><svg class="ic"><use href="#i-filter"/></svg></button>
        </div>
        <div class="table-wrap">
          <table class="batch-table">
            <thead>
              <tr><th>Batch</th><th>Source</th><th>Tests</th><th>Failing</th><th>Waiting</th><th>Status</th><th><span class="sr-only">Action</span></th></tr>
            </thead>
            <tbody id="batchRows">
              <tr class="empty-row"><td colspan="7">No batches waiting for review.</td></tr>
            </tbody>
          </table>
        </div>
        <p class="table-note">Batches with all <?= batch_required_tests() ?> required tests recorded and none failing can be released.</p>
      </section>
    </div>

    <!-- Right: failed tests, activity and passing rate -->
    <div class="adv-col">
      <div class="pair">
        <section class="card list-card" aria-labelledby="failTitle">
          <h2 class="list-title" id="failTitle">Recently Failed Tests</h2>
          <ul class="list" id="failList"><li class="list-empty">No failed tests.</li></ul>
          <p class="list-foot"><a class="text-link" href="testing-records.php">View all testing records</a></p>
        </section>

        <section class="card list-card" aria-labelledby="actTitle">
          <h2 class="list-title" id="actTitle">Recent Activity</h2>
          <ul class="list" id="actList"><li class="list-empty">No recent activity.</li></ul>
        </section>
      </div>

      <section class="card rate-card" aria-labelledby="rateTitle">
        <div class="card-head">
          <h2 id="rateTitle">Test Passing Rate</h2>
          <div class="selects">
            <label class="sr-only" for="rateGroup">Group by</label>
            <select class="select" id="rateGroup">
              <option value="category" selected>By Category</option>
              <option value="blend">By Blend</option>
            </select>
            <label class="sr-only" for="rateDays">Period</label>
            <select class="select" id="rateDays">
              <option value="7">Last 7 Days</option>
              <option value="30" selected>Last 30 Days</option>
              <option value="90">Last 90 Days</option>
              <option value="365">Last 12 Months</option>
            </select>
          </div>
        </div>
        <ul class="rates" id="rateList"></ul>
      </section>
    </div>

  </div>
</main>

<script>window.ADVISER_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/adviser-dashboard.js"></script>
</body>
</html>
