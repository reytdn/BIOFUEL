<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();   // not signed in -> login page; signed in but not an admin -> their own home

$shellTitle  = 'User Management';
$shellActive = 'manage-users';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>User Management - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <meta name="refresh-ms" content="<?= (int) LIVE_REFRESH_MS ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/admin-user-management.css">
</head>
<body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>

<main class="um">
  <div class="banner-error" id="errorBanner" role="alert" hidden></div>

  <div class="um-head">
    <div>
      <h1>User Management</h1>
    </div>
    <div class="um-actions">
      <button class="pill solid" id="addAccount" type="button">+ Add account</button>
    </div>
  </div>

  <section class="stats" aria-label="Summary">
    <div class="stat"><span class="stat-label">Accounts</span><b id="stTotal">–</b><small id="stTotalNote">&nbsp;</small></div>
    <div class="stat"><span class="stat-label">Access requests</span><b id="stReq">–</b><small>Waiting for review</small></div>
    <div class="stat"><span class="stat-label">Password requests</span><b id="stReset">–</b><small>Waiting for a reset</small></div>
    <div class="stat"><span class="stat-label">Needs attention</span><b id="stAttn">–</b><small id="stAttnNote">&nbsp;</small></div>
  </section>

  <section class="card" aria-label="User management">
    <div class="tabs" id="tabs" role="tablist">
      <button type="button" role="tab" data-tab="requests" aria-selected="true">Access requests <span class="count" id="cReq" hidden></span></button>
      <button type="button" role="tab" data-tab="resets" aria-selected="false">Password requests <span class="count" id="cReset" hidden></span></button>
      <button type="button" role="tab" data-tab="accounts" aria-selected="false">Accounts</button>
      <button type="button" role="tab" data-tab="activity" aria-selected="false">Activity</button>
    </div>

    <div id="panel-requests" role="tabpanel">
      <ul class="um-list" id="reqList"><li class="empty">Loading…</li></ul>
      <h3 class="sub-title">Recent decisions</h3>
      <ul class="um-list quiet" id="reqRecent"></ul>
    </div>

    <div id="panel-resets" role="tabpanel" hidden>
      <p class="hint-line">People who used “Forgot password?” appear here. Resetting gives them a temporary password to pass on; they choose a new one at their next sign-in.</p>
      <ul class="um-list" id="resetList"><li class="empty">Loading…</li></ul>
      <h3 class="sub-title">Recently handled</h3>
      <ul class="um-list quiet" id="resetRecent"></ul>
    </div>

    <div id="panel-accounts" role="tabpanel" hidden>
      <div class="toolbar">
        <input class="search wide" id="acctSearch" type="search" placeholder="Search name, email or account ID" aria-label="Search accounts">
        <select id="acctRole" aria-label="Filter by role">
          <option value="">All roles</option>
          <option value="admin">Admin</option><option value="operator">Operator</option>
          <option value="adviser">Adviser</option><option value="donor">Donor</option>
        </select>
        <select id="acctStatus" aria-label="Filter by status">
          <option value="">Any status</option>
          <option value="active">Active</option><option value="inactive">Inactive</option>
          <option value="locked">Locked</option><option value="must_change">Must change password</option>
        </select>
        <span class="toolbar-note" id="acctCount"></span>
      </div>
      <div class="table-wrap">
        <table class="tbl">
          <thead><tr><th>Account</th><th>Role</th><th>Affiliation</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
          <tbody id="acctRows"><tr><td colspan="6" class="empty">Loading…</td></tr></tbody>
        </table>
      </div>
    </div>

    <div id="panel-activity" role="tabpanel" hidden>
      <ul class="um-list quiet" id="activityList"><li class="empty">Loading…</li></ul>
    </div>
  </section>
</main>

<div class="shell-modal" id="umModal" hidden>
  <div class="um-dialog" id="umDialog" role="dialog" aria-modal="true" aria-labelledby="umDialogTitle"></div>
</div>

<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/admin-user-management.js"></script>
</body>
</html>
