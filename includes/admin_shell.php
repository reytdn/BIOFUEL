<?php
/**
 * Shared admin chrome: icon sprite, top bar, navigation drawer, log out prompt, toast.
 * Set these before including it (the pages live in /admin):
 *   $admin        the signed-in admin (from require_admin_page())
 *   $shellTitle   text under "BioLoop" in the top bar, e.g. 'Dashboard'
 *   $shellActive  which drawer item is highlighted, e.g. 'dashboard'
 */
$navItems = [
    // key,               label,                  icon,           link (null = no page yet)
    ['dashboard',         'Dashboard',            'i-home',       'dashboard.php'],
    ['bin-monitoring',    'Bin Monitoring',       'i-trash',      'bin-monitoring.php'],
    ['testing-records',   'Testing Records',      'i-flask',      'testing-records.php'],
    ['logistics',         'Logistics Operations', 'i-truck',      'logistics.php'],
    ['accounts-finances', 'Accounts & Billing',  'i-wallet',     'accounts.php'],
    ['donor-rewards',     'Donor Reward System',  'i-trophy',     'donor-rewards.php'],
    ['analytics',         'Analytics',            'i-chart',      'analytics.php'],
    ['reports',           'Reports Generation',   'i-file-chart', 'reports.php'],
];
// Sits at the bottom of the drawer, apart from the standard modules.
$navManageUsers = ['manage-users', 'Manage Users', 'i-users', 'user-management.php'];
require_once __DIR__ . '/user_admin.php';
$pending = um_pending_counts();                         // access requests + password requests waiting
$pendingTotal = $pending['requests'] + $pending['resets'];
?>
<svg class="sprite" width="0" height="0" aria-hidden="true">
  <symbol id="i-menu" viewBox="0 0 24 24"><path d="M4 6h16M4 12h16M4 18h16"/></symbol>
  <symbol id="i-recycle" viewBox="0 0 24 24"><path d="M7 19H4.8a1.8 1.8 0 0 1-1.6-2.7L7.2 9.5"/><path d="M11 19h8.2a1.8 1.8 0 0 0 1.6-2.7l-1.2-2.1"/><path d="m14 16-3 3 3 3"/><path d="M8.3 13.6 7.2 9.5 3.1 10.6"/><path d="m9.3 5.8 1.1-1.9a1.8 1.8 0 0 1 3.1 0l4 6.9"/><path d="m13.4 9.6 4.1 1.1 1.1-4.1"/></symbol>
  <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="i-bell" viewBox="0 0 24 24"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.94 1.94 0 0 0 3.4 0"/></symbol>
  <symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></symbol>
  <symbol id="i-arrow" viewBox="0 0 24 24"><path d="M5 12h14M12 5l7 7-7 7"/></symbol>
  <symbol id="i-arrow-up-right" viewBox="0 0 24 24"><path d="M7 7h10v10"/><path d="M7 17 17 7"/></symbol>
  <symbol id="i-pin" viewBox="0 0 24 24"><path d="M20 10c0 5-5.54 10.19-7.4 11.8a1 1 0 0 1-1.2 0C9.54 20.19 4 15 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/></symbol>
  <symbol id="i-truck" viewBox="0 0 24 24"><path d="M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2"/><path d="M15 18H9"/><path d="M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.62l-3.48-4.35A1 1 0 0 0 17.52 8H14"/><circle cx="17" cy="18" r="2"/><circle cx="7" cy="18" r="2"/></symbol>
  <symbol id="i-home" viewBox="0 0 24 24"><path d="M15 21v-8a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v8"/><path d="M3 10a2 2 0 0 1 .71-1.53l7-6a2 2 0 0 1 2.58 0l7 6A2 2 0 0 1 21 10v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"/></symbol>
  <symbol id="i-trash" viewBox="0 0 24 24"><path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/></symbol>
  <symbol id="i-flask" viewBox="0 0 24 24"><path d="M10 2v7.53a2 2 0 0 1-.21.9L4.72 20.55a1 1 0 0 0 .9 1.45h12.76a1 1 0 0 0 .9-1.45l-5.07-10.13a2 2 0 0 1-.21-.9V2"/><path d="M8.5 2h7"/><path d="M7 16h10"/></symbol>
  <symbol id="i-wallet" viewBox="0 0 24 24"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M12 10.5v7"/><path d="M14.4 12.2c-.4-.6-1.3-.9-2.4-.9-1.2 0-2.1.5-2.1 1.4 0 1.9 4.7.9 4.7 2.9 0 .9-1 1.5-2.5 1.5-1.1 0-2-.4-2.4-1"/></symbol>
  <symbol id="i-trophy" viewBox="0 0 24 24"><path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/></symbol>
  <symbol id="i-chart" viewBox="0 0 24 24"><path d="M3 3v16a2 2 0 0 0 2 2h16"/><path d="M18 17V9"/><path d="M13 17V5"/><path d="M8 17v-3"/></symbol>
  <symbol id="i-file-chart" viewBox="0 0 24 24"><path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7z"/><path d="M14 2v4a2 2 0 0 0 2 2h4"/><path d="M8 18v-2M12 18v-5M16 18v-3"/></symbol>
  <symbol id="i-users" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></symbol>
  <symbol id="i-lock" viewBox="0 0 24 24"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></symbol>
  <symbol id="i-help" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.7.3-1 .9-1 1.7"/><path d="M12 17h.01"/></symbol>
  <symbol id="i-logout" viewBox="0 0 24 24"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/></symbol>
</svg>

<header class="topbar">
  <button class="icon-btn plain" id="navBtn" type="button" aria-label="Open navigation" aria-controls="drawer" aria-expanded="false"><svg class="ic"><use href="#i-menu"/></svg></button>

  <div class="brand">
    <span class="brand-dot" aria-hidden="true"><svg class="ic"><use href="#i-recycle"/></svg></span>
    <div class="brand-text"><strong>BioLoop</strong><small><?= h($shellTitle) ?></small></div>
  </div>

  <div class="topbar-right">
    <div class="avatar" aria-hidden="true"><?= h($admin['initials']) ?></div>
    <div class="user"><strong><?= h($admin['display_name']) ?></strong><small><?= h($admin['affiliation']) ?></small></div>
    <div class="account" id="account">
      <button class="icon-btn round" id="accountBtn" type="button" aria-label="Account menu" aria-haspopup="menu" aria-expanded="false"><svg class="ic"><use href="#i-chevron"/></svg></button>
      <div class="account-pop" id="accountPop" role="menu" hidden>
        <?php if (!empty($shellFullMenu)): ?>
        <button class="account-link menu-ic" type="button" role="menuitem" data-todo><svg class="ic"><use href="#i-users"/></svg>My Account</button>
        <button class="account-link menu-ic" type="button" role="menuitem" data-todo><svg class="ic"><use href="#i-bell"/></svg>Notifications</button>
        <a class="account-link menu-ic" href="../change-password.php" role="menuitem"><svg class="ic"><use href="#i-lock"/></svg>Settings</a>
        <button class="account-link menu-ic" type="button" role="menuitem" data-todo><svg class="ic"><use href="#i-help"/></svg>Help and how it works</button>
        <button class="logout-btn" type="button" role="menuitem" data-logout><svg class="ic"><use href="#i-logout"/></svg> Log out</button>
        <?php else: ?>
        <p class="account-email"><b><?= h($admin['full_name']) ?></b><br><?= h($admin['code']) ?> &middot; <?= h($admin['email']) ?></p>
        <a class="account-link" href="../change-password.php" role="menuitem">Change password</a>
        <button class="logout-btn" type="button" role="menuitem" data-logout>Log out</button>
        <?php endif; ?>
      </div>
    </div>
    <button class="icon-btn round" type="button" aria-label="Notifications"><svg class="ic"><use href="#i-bell"/></svg></button>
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

  <div class="drawer-bottom">
    <?php [$key, $label, $icon, $href] = $navManageUsers; ?>
    <a class="nav-item<?= $key === $shellActive ? ' is-active' : '' ?>" href="<?= h($href) ?>"<?= $key === $shellActive ? ' aria-current="page"' : '' ?>><svg class="ic"><use href="#<?= h($icon) ?>"/></svg><?= h($label) ?><?php if ($pendingTotal > 0): ?><span class="nav-badge" title="Waiting for review"><?= (int) $pendingTotal ?></span><?php endif; ?></a>
  </div>
</nav>

<div class="shell-modal" id="logoutModal" hidden>
  <div class="shell-dialog" role="dialog" aria-modal="true" aria-labelledby="logoutTitle">
    <span class="shell-dialog-icon"><svg class="ic"><use href="#i-logout"/></svg></span>
    <h2 id="logoutTitle">Log out of BioLoop?</h2>
    <?php if (!empty($shellFullMenu)): ?><p style="margin-top:8px;color:var(--muted)">You will need to sign in again to see your reports.</p><?php endif; ?>
    <form method="post" action="../logout.php" class="shell-dialog-actions">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button type="button" class="shell-btn shell-btn-cancel" data-logout-cancel>Cancel</button>
      <button type="submit" class="shell-btn shell-btn-danger">Log out</button>
    </form>
  </div>
</div>

<div class="toast" id="toast" role="status" aria-live="polite"></div>
