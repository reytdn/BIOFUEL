<?php
/**
 * Shared adviser chrome: icon sprite, top bar with the pill navigation, navigation drawer, log out prompt, toast.
 * Same markup and ids as the admin shell, so assets/js/admin-shell.js drives it. Set these before including it
 * (the pages live in /adviser):
 *   $adviser      the signed-in adviser (from require_role_page('adviser'))
 *   $shellTitle   text under "BioLoop" in the top bar, e.g. 'Dashboard'
 *   $shellActive  which item is highlighted, e.g. 'dashboard'
 */
$navItems = [
    // key,              label,             icon,          link (null = no page yet)
    ['dashboard',       'Dashboard',       'i-home',      'dashboard.php'],
    ['testing-records', 'Testing Records', 'i-flask',     'testing-records.php'],
    ['batch-history',   'Batch History',   'i-history',   'batch-history.php'],
    ['reports',         'Reports',         'i-file-chart', 'reports.php'],
];
?>
<svg class="sprite" width="0" height="0" aria-hidden="true">
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
  <symbol id="i-recycle" viewBox="0 0 24 24"><path d="M7 19H4.8a1.8 1.8 0 0 1-1.6-2.7L7.2 9.5"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.6-2.7l-1.2-2.1"/><path d="m14 16-3 3 3 3"/><path d="M8.3 13.6 7.2 9.5 3.1 10.6"/><path d="m9.3 5.8 1.1-1.9a1.8 1.8 0 0 1 3.1 0l4 6.9"/><path d="m13.4 9.6 4.1 1.1 1.1-4.1"/></symbol>
  <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="i-bell" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></symbol>
  <symbol id="i-home" viewBox="0 0 24 24"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .71-1.53l7-6a2 2 0 0 1 2.58 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></symbol>
  <symbol id="i-flask" viewBox="0 0 24 24"><path d="M10 2v7.53a2 2 0 0 1-.21.9L4.72 20.55a1 1 0 0 0 .9 1.45h12.76a1 1 0 0 0 .9-1.45l-5.07-10.13a2 2 0 0 1-.21-.9V2"/><path d="M8.5 2h7"/><path d="M7 16h10"/></symbol>
  <symbol id="i-history" viewBox="0 0 24 24"><path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></symbol>
  <symbol id="i-file-chart" viewBox="0 0 24 24"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M8 18v-2M12 18v-5M16 18v-3"/></symbol>
  <symbol id="i-search" viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></symbol>
  <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
  <symbol id="i-filter" viewBox="0 0 24 24"><path d="M22 3H2l8 9.46V19l4 2v-8.54z"/></symbol>
  <symbol id="i-external" viewBox="0 0 24 24"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></symbol>
</svg>

<header class="topbar adv-topbar">
  <button class="icon-btn plain" id="navBtn" type="button" aria-label="Open navigation" aria-controls="drawer" aria-expanded="false"><svg class="ic"><use href="#i-menu"/></svg></button>

  <div class="brand">
    <span class="brand-dot" aria-hidden="true"><svg class="ic"><use href="#i-recycle"/></svg></span>
    <div class="brand-text"><strong>BioLoop</strong><small><?= h($shellTitle) ?></small></div>
  </div>

  <nav class="pill-nav" aria-label="Main">
    <?php foreach ($navItems as [$key, $label, $icon, $href]): ?>
      <?php if ($href !== null): ?>
        <a class="pill-tab<?= $key === $shellActive ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $shellActive ? ' aria-current="page"' : '' ?>><?= h($label) ?></a>
      <?php else: ?>
        <button class="pill-tab" type="button" data-todo><?= h($label) ?></button>
      <?php endif; ?>
    <?php endforeach; ?>
  </nav>

  <div class="topbar-right">
    <div class="avatar" aria-hidden="true"><?= h($adviser['initials']) ?></div>
    <div class="user"><strong><?= h($adviser['display_name']) ?></strong><small><?= h($adviser['affiliation']) ?></small></div>
    <div class="account" id="account">
      <button class="icon-btn round" id="accountBtn" type="button" aria-label="Account menu" aria-haspopup="menu" aria-expanded="false"><svg class="ic"><use href="#i-chevron"/></svg></button>
      <div class="account-pop" id="accountPop" role="menu" hidden>
        <p class="account-email"><b><?= h($adviser['full_name']) ?></b><br><?= h($adviser['code']) ?> &middot; <?= h($adviser['email']) ?></p>
        <a class="account-link" href="../change-password.php" role="menuitem">Change password</a>
        <button class="logout-btn" type="button" role="menuitem" data-logout>Log out</button>
      </div>
    </div>
    <button class="icon-btn round" type="button" aria-label="Notifications" data-todo><svg class="ic"><use href="#i-bell"/></svg></button>
  </div>
</header>

<div class="drawer-overlay" id="drawerOverlay"></div>
<nav class="drawer" id="drawer" aria-label="Main navigation">
  <p class="drawer-label">Navigation</p>
  <?php foreach ($navItems as [$key, $label, $icon, $href]): ?>
    <?php if ($href !== null): ?>
      <a class="nav-item<?= $key === $shellActive ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $shellActive ? ' aria-current="page"' : '' ?>><svg class="ic"><use href="#<?= h($icon) ?>"/></svg><?= h($label) ?></a>
    <?php else: ?>
      <button class="nav-item" type="button" data-todo><svg class="ic"><use href="#<?= h($icon) ?>"/></svg><?= h($label) ?></button>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>

<div class="shell-modal" id="logoutModal" hidden>
  <div class="shell-dialog" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <span class="shell-dialog-icon"><svg class="ic"><use href="#i-logout"/></svg></span>
    <h2 id="logoutTitle">Log out of BioLoop?</h2>
    <form method="post" action="../logout.php" class="shell-dialog-actions">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button type="button" class="shell-btn shell-btn-cancel" data-logout-cancel>Cancel</button>
      <button type="submit" class="shell-btn shell-btn-danger">Log out</button>
    </form>
  </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
