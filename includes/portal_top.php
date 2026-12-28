<?php
/**
 * Shared top of every donor / operator page. Set before including:
 *   $user    from require_role_page()
 *   $title   browser tab title
 *   $active  highlighted tab key
 */
$isDonor = $user['level'] === 'donor';
$name    = $isDonor && $user['affiliation'] !== 'Individual' ? $user['affiliation'] : $user['display_name'];
$tabs    = $isDonor
    ? ['dashboard' => ['Dashboard', 'dashboard.php'], 'donations' => ['My Donations', 'donations.php'],
       'rewards' => ['Rewards', 'rewards.php'], 'notifications' => ['Notifications', 'notifications.php']]
    : ['dashboard' => ['Dashboard', 'dashboard.php'], 'bins' => ['Bin Monitoring', 'bin-monitoring.php'],
       'batches' => ['Batch Records', 'batch-records.php'], 'testing' => ['Testing Records', 'testing-records.php'],
       'logistics' => ['Logistics', 'logistics.php']];
$opUnread = 0;
if (!$isDonor) {
    require_once __DIR__ . '/operator_portal.php';
    $opUnread = unread_count((int) $user['id']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($title) ?> | BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/portal.css">
  <?php if (!$isDonor): ?><link rel="stylesheet" href="../assets/css/operator.css"><?php endif; ?>
</head>
<body data-role="<?= h($user['level']) ?>">
<?php require __DIR__ . '/portal_icons.php'; ?>

<header class="top">
  <div class="top-in">
    <a class="brand" href="dashboard.php">
      <span class="brand-dot"><svg class="ic"><use href="#i-recycle"/></svg></span>
      <span><b>BioLoop</b><small><?= $isDonor ? 'Donor Portal' : 'Operator' ?></small></span>
    </a>

    <nav class="tabs-nav" aria-label="Main">
      <ul>
        <?php foreach ($tabs as $key => [$label, $href]): ?>
          <li>
            <?php if ($href === null): ?>
              <span class="tab is-off" title="Coming soon"><?= h($label) ?></span>
            <?php else: ?>
              <a class="tab" href="<?= h($href) ?>" <?= $key === $active ? 'aria-current="page"' : '' ?>><?= h($label) ?><?php if ($key === 'notifications'): ?><span class="count" data-unread hidden></span><?php endif; ?></a>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <div class="me">
      <button type="button" class="me-btn" id="meBtn" aria-haspopup="menu" aria-expanded="false">
        <span class="avatar"><?= h($user['initials']) ?></span>
        <span class="me-text"><b><?= h($name) ?></b><small><?= $isDonor ? 'Donor' : 'Team member' ?></small></span>
        <span class="me-caret"><svg class="ic"><use href="#i-chevron"/></svg></span>
      </button>
      <div class="menu" id="meMenu" role="menu" hidden>
        <div class="menu-who"><b><?= h($user['full_name']) ?></b><small><?= h($user['email']) ?></small></div>
        <a role="menuitem" href="account.php"><svg class="ic"><use href="#i-user"/></svg>My account</a>
        <?php if ($isDonor): ?>
          <a role="menuitem" href="notifications.php"><svg class="ic"><use href="#i-bell"/></svg>Notifications<span class="pill" data-unread-pill hidden></span></a>
          <a role="menuitem" href="rewards.php"><svg class="ic"><use href="#i-gift"/></svg>My rewards<span class="pill" data-points-pill hidden></span></a>
          <a role="menuitem" href="rewards.php#how-it-works"><svg class="ic"><use href="#i-help"/></svg>Help and how it works</a>
        <?php else: ?>
          <a role="menuitem" href="activity-log.php"><svg class="ic"><use href="#i-clipboard"/></svg>My activity log</a>
          <a role="menuitem" href="notifications.php"><svg class="ic"><use href="#i-bell"/></svg>Notifications<?php if ($opUnread): ?><span class="pill"><?= (int) $opUnread ?> new</span><?php endif; ?></a>
          <a role="menuitem" href="help.php"><svg class="ic"><use href="#i-help"/></svg>Help and guides</a>
        <?php endif; ?>
        <button type="button" role="menuitem" class="is-danger" id="logoutBtn"><svg class="ic"><use href="#i-logout"/></svg>Log out</button>
      </div>
    </div>
  </div>
</header>

<main class="page">
  <p class="banner" id="banner" role="alert" hidden></p>
