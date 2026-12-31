<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();   // not signed in -> login page; signed in but not an admin -> their own home

// The standard modules. href = null means the module has no page yet.
$modules = [
    ['Bin Monitoring',                    'Live weight, fill level and lid status from every SmartBin.', 'i-trash',      'bin-monitoring.php'],
    ['Donor Reward System',               'Recognize and reward donors for every verified deposit.',     'i-trophy',     'donor-rewards.php'],
    ['Analytics',                         'Collection trends and performance across sites and time.',    'i-chart',      null],
    ['Logistics Operations',              'Bin pickups, and deliveries of released batches to pilot recipients.',        'i-truck',      'logistics.php'],
    ['Testing Records',                   'Lab results and FFA checks for each feedstock batch.',        'i-flask',      'testing-records.php'],
    ['Reports Generation',                'Export traceability and accountability reports.',             'i-file-chart', 'reports.php'],
];
$wide = ['Sales, Billing & Financial Records', 'Invoices, sales and financial records tied to every delivery.', 'i-wallet', 'accounts.php'];
$moduleCount = count($modules) + 1;

$shellTitle  = 'Dashboard';
$shellActive = 'dashboard';

function module_card(array $m, bool $wide = false): void
{
    [$title, $desc, $icon, $href] = $m;
    $cls   = 'module' . ($wide ? ' module-wide' : '');
    $attrs = $href !== null ? 'href="' . h($href) . '"' : 'type="button" data-todo';
    $tag   = $href !== null ? 'a' : 'button';
    ?>
    <<?= $tag ?> class="<?= $cls ?>" <?= $attrs ?>>
      <span class="module-icon"><svg class="ic"><use href="#<?= h($icon) ?>"/></svg></span>
      <span class="module-go" aria-hidden="true"><svg class="ic"><use href="#i-arrow-up-right"/></svg></span>
      <span class="module-text"><strong><?= h($title) ?></strong><small><?= h($desc) ?></small></span>
    </<?= $tag ?>>
    <?php
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Dashboard - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>

<main class="dash">

  <!-- Left: platform panel -->
  <section class="hero" aria-label="BioLoop Web Platform">
    <p class="hero-eyebrow">Web platform</p>
    <h2>BioLoop Web Platform</h2>
    <p class="hero-sub">Digital backbone of the end-to-end biofuel solution.</p>
    <p class="hero-quote">Coordinating collection, traceability, testing, delivery, and accountability across the BioLoop ecosystem.</p>

    <div class="hero-foot">
      <p class="hero-count"><?= (int) $moduleCount ?> modules available</p>
      <button class="hero-btn" id="openBins" type="button">View SmartBins</button>
      <p class="hero-status"><span class="status-dot" id="sysDot"></span><span id="sysText">Checking SmartBins...</span></p>
    </div>
  </section>

  <!-- Right: modules -->
  <section class="dash-main">
    <div class="dash-head">
      <div>
        <p class="eyebrow">Modules</p>
        <h1>Welcome Back, <?= h($admin['first_name']) ?></h1>
      </div>
      <div class="date-chip" title="Today">
        <span class="date-day" id="dateDay"></span>
        <span id="dateText"></span>
      </div>
    </div>

    <div class="module-grid">
      <?php foreach ($modules as $m) { module_card($m); } ?>
      <?php module_card($wide, true); ?>
    </div>
  </section>
</main>

<!-- SmartBins overview -->
<div class="shell-modal" id="binsModal" hidden>
  <div class="bins-dialog" role="dialog" aria-modal="true" aria-labelledby="binsTitle">
    <div class="bins-head">
      <h2 id="binsTitle">SmartBins Overview</h2>
      <span class="bins-count" id="binsCount"></span>
      <button class="icon-btn plain" id="binsClose" type="button" aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    </div>
    <ul class="bins-list" id="binsList" aria-live="polite"><li class="bins-msg">Loading...</li></ul>
  </div>
</div>

<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/dashboard.js"></script>
</body>
</html>
