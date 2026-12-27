<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/testing.php';
$admin = require_admin_page();

$shellTitle  = 'Testing Records';
$shellActive = 'testing-records';
$v = fn (string $p) => $p . '?v=' . filemtime(__DIR__ . '/' . $p);   // so browsers do not keep an old copy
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
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-base.css') ?>">
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-testing.css') ?>">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>

<main class="tr-main">
  <p class="banner" id="banner" role="alert" hidden></p>

  <div class="tr-head">
    <div>
      <h1>Testing Records</h1>
      <p class="tr-sub">Lab results and FFA checks for each feedstock batch. <span class="live" id="live">Connecting…</span></p>
    </div>
    <div class="tr-actions">
      <nav class="tr-tabs" role="tablist" aria-label="Testing records sections">
        <button type="button" role="tab" data-tab="records">Records</button>
        <button type="button" role="tab" data-tab="batches">Batches</button>
        <button type="button" role="tab" data-tab="config">Configuration</button>
        <button type="button" role="tab" data-tab="activity">Activity Log</button>
      </nav>
      <button type="button" class="head-btn" id="exportBtn">Export</button>
      <button type="button" class="head-btn solid" id="newBtn">+ <span id="newLabel">New Record</span></button>
    </div>
  </div>

  <section class="stats" aria-label="Testing summary">
    <div class="stat"><span class="stat-label">Test records</span><b id="sumTotal">–</b><small>All time</small></div>
    <div class="stat"><span class="stat-label">Passed</span><b id="sumPass">–</b><small>Within the limit</small></div>
    <div class="stat"><span class="stat-label">Failed</span><b id="sumFail">–</b><small>Outside the limit</small></div>
    <div class="stat"><span class="stat-label">Batches pending</span><b id="sumPending">–</b><small>Not yet released, held or rejected</small></div>
  </section>

  <div class="tr-grid" id="grid">
    <section class="box list">
      <form class="filters" id="filters" role="search" onsubmit="return false"></form>
      <div class="table-wrap"><table><thead id="thead"></thead><tbody id="rows"></tbody></table></div>
      <div class="pager">
        <p id="showing"></p>
        <div><button type="button" class="btn" id="prevBtn" hidden>&lsaquo;&ensp;Previous</button>
             <button type="button" class="btn" id="nextBtn">Next&ensp;&rsaquo;</button></div>
      </div>
    </section>
    <aside class="box panel" id="panel" aria-label="Details"></aside>
  </div>
</main>

<dialog id="dlg" aria-labelledby="dlgTitle"></dialog>

<script src="<?= $v('../assets/js/admin-shell.js') ?>"></script>
<script src="<?= $v('../assets/js/admin-testing.js') ?>"></script>
</body>
</html>
