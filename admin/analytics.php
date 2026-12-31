<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();
require_once __DIR__ . '/../includes/analytics.php';

if (isset($_GET['data'])) {
    header('Content-Type: application/json');
    $in = fn (string $k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';
    $tab = isset(AN_TABS[$in('data')]) ? $in('data') : 'overview';
    $days = in_array((int) $in('days'), [0,7,30,90,183], true) ? (int) $in('days') : 30;
    try { echo json_encode(an_data($tab, $days, $in('grp'))); }
    catch (Throwable $e) { error_log($e->getMessage()); http_response_code(500); echo json_encode(['error'=>APP_DEBUG ? $e->getMessage() : 'Could not load analytics.']); }
    exit;
}
$shellTitle = 'Analytics'; $shellActive = 'analytics'; $shellFullMenu = true;
$v = fn (string $p) => $p . '?v=' . filemtime(__DIR__ . '/' . $p);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Analytics - BioLoop</title>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-base.css') ?>">
  <link rel="stylesheet" href="<?= $v('../assets/css/admin-analytics.css') ?>">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>
<div class="an-band">
  <div><p>Admin / Analytics</p>
    <nav aria-label="Analytics sections"><?php foreach (AN_TABS as $key => $label): ?><a href="#<?= h($key) ?>"><?= h($label) ?></a><?php endforeach; ?></nav></div>
  <button type="button" id="export">Export CSV</button>
</div>
<main class="an">
  <select id="days" aria-label="Date range"><option value="30">Last 30 Days</option><option value="7">Last 7 Days</option><option value="90">Last 90 Days</option><option value="183" selected>Last 6 Months</option><option value="0">All time</option></select>
  <p id="msg" role="alert" hidden></p>
  <div id="kpis"></div>
  <div class="an-grid"><div id="main"></div><div id="side"></div></div>
</main>
<script src="<?= $v('../assets/js/admin-shell.js') ?>"></script>
<script src="<?= $v('../assets/js/admin-analytics.js') ?>"></script>
</body>
</html>
