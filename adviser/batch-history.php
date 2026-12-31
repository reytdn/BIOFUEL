<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/batch_profile.php';
$adviser = require_role_page('adviser');   // not signed in -> adviser login; signed in as another role -> their own home

$shellTitle  = 'Batch History';
$shellActive = 'batch-history';

// Arriving from a testing record (?batch=UCO-26-0007): all time, on the page that holds the batch, with it selected.
$want = preg_match('/^UCO-\d{2}-\d{4}$/', (string) ($_GET['batch'] ?? '')) ? $_GET['batch'] : '';
$days = $want !== '' ? 0 : 30;

try {
    $initial = batch_history('', $days, '', '', $want !== '' ? 0 : 1, $want);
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
  <title>Batch History - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-base.css">
  <link rel="stylesheet" href="../assets/css/adviser-testing.css">
  <link rel="stylesheet" href="../assets/css/adviser-batches.css">
</head>
<body>
<?php require __DIR__ . '/../includes/adviser_shell.php'; ?>

<main class="adv">

  <div class="adv-head">
    <div class="title-row">
      <h1>Batch History</h1>
      <span class="chip-ro"><svg class="ic"><use href="#i-lock"/></svg>Read-Only</span>
    </div>
    <div class="date-chip" title="Today">
      <span class="date-day" id="dateDay"></span>
      <span id="dateText"></span>
    </div>
  </div>

  <p class="banner" id="banner" role="alert" hidden></p>

  <div class="tr-grid">

    <section class="card list-pane" aria-label="Batches">
      <form class="filters" id="filters" onsubmit="return false" role="search">
        <div class="field grow">
          <label for="fQ">Batch ID</label>
          <div class="search">
            <input class="input" id="fQ" type="search" maxlength="30" autocomplete="off" placeholder="e.g. UCO-26-0007">
            <svg class="ic" aria-hidden="true"><use href="#i-search"/></svg>
          </div>
        </div>
        <div class="field">
          <label for="fDays">Date Converted</label>
          <select class="select" id="fDays">
            <?php foreach ([7 => 'Last 7 Days', 30 => 'Last 30 Days', 90 => 'Last 90 Days', 365 => 'Last 12 Months', 0 => 'All Time'] as $v => $l): ?>
              <option value="<?= $v ?>"<?= $v === $days ? ' selected' : '' ?>><?= h($l) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="field">
          <label for="fSource">Feedstock Source</label>
          <select class="select" id="fSource"><option value="">All</option></select>
        </div>
        <div class="field">
          <label for="fStage">Status</label>
          <select class="select" id="fStage">
            <option value="">All</option>
            <?php foreach (BATCH_STATUS_UI as $n => [$label]): ?><option value="<?= h($n) ?>"><?= h($label) ?></option><?php endforeach; ?>
          </select>
        </div>
      </form>

      <div class="table-wrap">
        <table class="rec-table bh-table">
          <thead>
            <tr><th>Batch</th><th>Source</th><th>Date Converted</th><th>Starting UCO</th><th>% FFA</th><th>FAME Yield</th><th>Conversion</th><th>Status</th></tr>
          </thead>
          <tbody id="recRows">
            <tr class="empty-row"><td colspan="8">No batches match these filters.</td></tr>
          </tbody>
        </table>
      </div>

      <div class="pager">
        <p id="showing">No batches</p>
        <div class="pager-btns">
          <button class="btn-outline" type="button" id="prevBtn" disabled>&lsaquo; Previous</button>
          <button class="btn-outline" type="button" id="nextBtn" disabled>Next &rsaquo;</button>
        </div>
      </div>
    </section>

    <aside class="card detail profile-pane" id="detail" aria-live="polite" aria-label="Batch profile">
      <p class="detail-empty">Select a batch to see its profile.</p>
    </aside>

  </div>
</main>

<script>window.HISTORY_INITIAL = <?= json_encode($initial, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?>; window.HISTORY_WANT = <?= json_encode($want) ?>;</script>
<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/adviser-profile.js"></script>
<script src="../assets/js/adviser-batches.js"></script>
</body>
</html>
