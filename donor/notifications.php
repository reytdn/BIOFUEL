<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'Notifications';
$active  = 'notifications';
$scripts = ['donor-common.js', 'donor-notifications.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Notifications</h1><p class="muted">Updates about your deposits, BioPoints and rewards. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><button type="button" class="btn soft" id="readAll" disabled><svg class="ic"><use href="#i-check"/></svg>Mark all as read</button></div>
  </div>

  <div class="grid two">
    <section class="card">
      <div class="card-head"><h2>Inbox</h2>
        <div class="seg" id="filters" role="tablist">
          <button type="button" role="tab" data-value="all" aria-selected="true">All</button>
          <button type="button" role="tab" data-value="points" aria-selected="false">Points</button>
          <button type="button" role="tab" data-value="deposits" aria-selected="false">Deposits</button>
          <button type="button" role="tab" data-value="rewards" aria-selected="false">Rewards</button>
        </div>
      </div>
      <div id="inbox"></div>
    </section>
    <div class="stack">
      <section class="card">
        <span class="label">ALERT SETTINGS</span><h2>How you hear from us</h2>
        <ul class="rows">
          <li class="setting"><span class="grow"><b>SMS</b><small>Preference only. Text sending is not connected yet.</small></span><button type="button" class="toggle" role="switch" data-alert="sms" aria-checked="false" aria-label="SMS"></button></li>
          <li class="setting"><span class="grow"><b>In-app</b><small>Pop-up when something new arrives</small></span><button type="button" class="toggle" role="switch" data-alert="in_app" aria-checked="false" aria-label="In-app"></button></li>
          <li class="setting"><span class="grow"><b>Reward reminders</b><small>When a reward becomes available</small></span><button type="button" class="toggle" role="switch" data-alert="reward_reminders" aria-checked="false" aria-label="Reward reminders"></button></li>
        </ul>
      </section>
      <section class="card dark"><span class="label">UNREAD</span><div class="big"><b id="sUnread">–</b></div><p id="sUnreadNote">&nbsp;</p></section>
    </div>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
