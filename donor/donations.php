<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'My Donations';
$active  = 'donations';
$scripts = ['donor-common.js', 'donor-donations.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>My Donations</h1><p class="muted">Every deposit of used cooking oil you have made. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><button type="button" class="btn soft" id="csvBtn"><svg class="ic"><use href="#i-download"/></svg>Download history</button><a class="btn" href="scan.php">Scan bin QR</a></div>
  </div>

  <div class="stats three">
    <button type="button" class="stat" data-filter="verified"><span class="label">TOTAL VOLUME</span><span class="value"><b id="sLiters">–</b> L</span><small>Verified deposits</small></button>
    <button type="button" class="stat" data-filter="all"><span class="label">DEPOSITS</span><span class="value"><b id="sCount">–</b></span><small id="sCountNote">&nbsp;</small></button>
    <a class="stat" href="rewards.php"><span class="label">BIOPOINTS EARNED</span><span class="value"><b id="sEarned">–</b> pts</span><small id="sRate">&nbsp;</small></a>
  </div>

  <div class="grid two">
    <section class="card">
      <div class="card-head"><h2>Donation history</h2>
        <div class="seg" id="filters" role="tablist">
          <button type="button" role="tab" data-value="all" aria-selected="true">All</button>
          <button type="button" role="tab" data-value="verified" aria-selected="false">Verified</button>
          <button type="button" role="tab" data-value="pending" aria-selected="false">Pending</button>
          <button type="button" role="tab" data-value="rejected" aria-selected="false">Rejected</button>
        </div>
      </div>
      <p class="chip-row" id="monthChip" hidden></p>
      <div class="table-wrap">
        <table>
          <thead><tr>
            <th><button type="button" data-sort="code">DEPOSIT</button></th><th><button type="button" data-sort="created_at">DATE</button></th>
            <th><button type="button" data-sort="bin_code">SMART BIN</button></th><th><button type="button" data-sort="liters">VOLUME</button></th>
            <th><button type="button" data-sort="points">POINTS</button></th><th>STATUS</th>
          </tr></thead>
          <tbody id="tbody"></tbody>
        </table>
      </div>
    </section>
    <div class="stack">
      <section class="card">
        <div class="card-head"><h2>Volume by month</h2><span class="muted">liters</span></div>
        <div class="bars" id="months"></div>
        <small class="muted">Click a month to filter the table.</small>
      </section>
      <section class="card dark" id="nextCard" hidden></section>
    </div>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
