<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();
$shellTitle = 'Reports Generation';
$shellActive = 'reports';
$shellFullMenu = true;
$v = fn (string $p) => $p . '?v=' . filemtime(__DIR__ . '/' . $p);
$sel = fn (string $id, string $label, array $opts) => "<label class=\"f\"><span>$label</span><select id=\"$id\" name=\"$id\">" . implode('', array_map(fn ($k, $t) => "<option value=\"$k\">$t</option>", array_keys($opts), $opts)) . '</select></label>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Reports Generation - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-base.css') ?>">
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-reports.css') ?>">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>
<div class="band">
  <p>Admin / Reports Generation</p>
  <nav aria-label="Reports sections"><a href="#dashboard">Dashboard</a><a href="#requests">Export Requests</a><a href="#log">Log</a></nav>
</div>
<main>
  <p class="banner" id="banner" role="alert" hidden></p>

  <section class="view dash" id="v-dashboard">
    <form class="box gen" id="gen">
      <h2>Generate a report</h2>
      <div class="types" id="types" role="radiogroup" aria-label="Report type"></div>
      <div class="opts">
        <?= $sel('days', 'Date range', [30 => 'Last 30 Days', 7 => 'Last 7 Days', 90 => 'Last 90 Days', 0 => 'All time']) ?>
        <?= $sel('scope', 'Batch', [0 => 'All']) ?>
        <fieldset><legend>Format</legend><div class="seg"><?php foreach (['pdf' => 'PDF', 'xlsx' => 'Excel', 'csv' => 'CSV'] as $k => $t): ?><label><input type="radio" name="format" value="<?= $k ?>"<?= $k === 'xlsx' ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach; ?></div></fieldset>
      </div>
      <fieldset><legend>Purpose</legend><div class="seg"><?php foreach (['internal' => 'Internal monitoring', 'adviser' => 'Adviser submission', 'evaluator' => 'Evaluator submission'] as $k => $t): ?><label><input type="radio" name="purpose" value="<?= $k ?>"<?= $k === 'internal' ? ' checked' : '' ?>><span><?= $t ?></span></label><?php endforeach; ?></div></fieldset>
      <div class="checks"><?php foreach (['summary' => 'Summary', 'tables' => 'Detailed tables', 'charts' => 'Charts', 'remarks' => 'Adviser remarks &amp; sign-offs'] as $k => $t): ?><label><input type="checkbox" name="sections" value="<?= $k ?>" checked><?= $t ?></label><?php endforeach; ?></div>
      <div class="foot"><button class="btn solid" id="go">Generate</button></div>
    </form>
    <div class="side">
      <section class="box"><header><h2 id="pendingTitle">Export requests</h2><a href="#requests">View all</a></header><ul id="pending"></ul></section>
      <section class="box"><header><h2>Recent generations</h2><a href="#log">View logs</a></header><ul id="recent"></ul></section>
    </div>
  </section>

  <section class="view req" id="v-requests">
    <div>
      <div class="stats" id="stats"></div>
      <div class="box">
        <h2 class="pad">Export requests</h2>
        <form class="filters" id="filters" onsubmit="return false">
          <label class="f"><span>Request ID</span><input type="search" name="q" maxlength="12"></label>
          <?= $sel('fdays', 'Date range', [30 => 'Last 30 Days', 7 => 'Last 7 Days', 0 => 'All time']) ?>
          <?= $sel('type', 'Report type', ['' => 'All']) ?>
          <?= $sel('by', 'Requested by', [0 => 'Anyone']) ?>
          <?= $sel('status', 'Status', ['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'expired' => 'Expired']) ?>
        </form>
        <div class="wrap"><table><thead><tr><th>Request ID<th>Requested by<th>Report type<th>Scope<th>Format<th>Date requested<th>Status</thead><tbody id="rows"></tbody></table></div>
        <div class="pager"><p id="showing"></p><div><button type="button" class="btn" id="prev">&lsaquo; Previous</button> <button type="button" class="btn" id="next">Next &rsaquo;</button></div></div>
      </div>
    </div>
    <aside class="box" id="panel" aria-label="Request details"></aside>
  </section>

  <section class="view" id="v-log">
    <div class="box"><h2 class="pad">Report log</h2><div class="wrap"><table><thead><tr><th>Date and time<th>Action<th>By<th>Report or request</thead><tbody id="logs"></tbody></table></div></div>
  </section>
</main>
<script src="<?= $v('../assets/js/admin-shell.js') ?>"></script>
<script src="<?= $v('../assets/js/admin-reports.js') ?>"></script>
</body>
</html>
