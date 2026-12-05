<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();   // not signed in -> login page; signed in but not an admin -> their own home
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Bin Monitoring - BioLoop</title>
  <meta name="csrf-token" content="<?= h(csrf_token()) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
  <link rel="stylesheet" href="../assets/css/admin-base.css">
  <link rel="stylesheet" href="../assets/css/bin-monitoring.css">
</head>
<body>

<!-- Icon sprite -->
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
  <symbol id="i-wifi" viewBox="0 0 24 24"><path d="M5 12.55a11 11 0 0 1 14.08 0"/><path d="M1.42 9a16 16 0 0 1 21.16 0"/><path d="M8.53 16.11a6 6 0 0 1 6.95 0"/><path d="M12 20h.01"/></symbol>
  <symbol id="i-wifi-off" viewBox="0 0 24 24"><path d="M12 20h.01"/><path d="M8.5 16.43a5 5 0 0 1 7 0"/><path d="M5 12.86a10 10 0 0 1 5.17-2.69"/><path d="M19 12.86a10 10 0 0 0-2-1.52"/><path d="M2 8.82a15 15 0 0 1 4.18-2.65"/><path d="M22 8.82a15 15 0 0 0-11.29-3.76"/><path d="m2 2 20 20"/></symbol>
  <symbol id="i-thermo" viewBox="0 0 24 24"><path d="M14 4v10.54a4 4 0 1 1-4 0V4a2 2 0 0 1 4 0Z"/></symbol>
  <symbol id="i-shield" viewBox="0 0 24 24"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8.5 12 2.5 2.5 4.5-5"/></symbol>
  <symbol id="i-sliders" viewBox="0 0 24 24"><path d="M20 7h-9"/><path d="M14 17H5"/><circle cx="17" cy="17" r="3"/><circle cx="7" cy="7" r="3"/></symbol>
  <symbol id="i-battery" viewBox="0 0 24 24"><rect x="2" y="7" width="16" height="10" rx="2"/><path d="M22 11v2"/><path d="M6 11v2M10 11v2M14 11v2"/></symbol>
  <symbol id="i-refresh" viewBox="0 0 24 24"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></symbol>
  <symbol id="i-layers" viewBox="0 0 24 24"><path d="m12.83 2.18a2 2 0 0 0-1.66 0L2.6 6.08a1 1 0 0 0 0 1.83l8.58 3.91a2 2 0 0 0 1.66 0l8.58-3.9a1 1 0 0 0 0-1.83Z"/><path d="m22 17.65-9.17 4.16a2 2 0 0 1-1.66 0L2 17.65"/><path d="m22 12.65-9.17 4.16a2 2 0 0 1-1.66 0L2 12.65"/></symbol>
  <symbol id="i-nav" viewBox="0 0 24 24"><path d="M12 3 4 21l8-4 8 4z" fill="currentColor"/></symbol>
  <symbol id="i-calendar" viewBox="0 0 24 24"><path d="M8 2v4M16 2v4"/><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M3 10h18"/></symbol>
  <symbol id="i-popout" viewBox="0 0 24 24"><path d="M15 3h6v6"/><path d="M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/></symbol>
  <symbol id="i-alert" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></symbol>
</svg>

<?php
$shellTitle  = 'Bin Monitoring';
$shellActive = 'bin-monitoring';
require __DIR__ . '/../includes/admin_shell.php';
?>

<main class="page">
  <div class="banner-error" id="errorBanner" role="alert" hidden></div>

  <div class="controls">
    <div class="bin-select" id="binSelect">
      <button class="bin-btn" id="binBtn" type="button" aria-haspopup="menu" aria-expanded="false">
        <span class="dot" id="binDot"></span>
        <span id="binBtnLabel">Loading...</span>
        <svg class="ic chev"><use href="#i-chevron"/></svg>
      </button>
      <div class="bin-menu" id="binMenu" role="menu" hidden></div>
    </div>

    <div class="date-chip" title="Today">
      <span class="date-day" id="dateDay"></span>
      <span id="dateText"></span>
    </div>
  </div>

  <div class="layout">

    <!-- Status + map -->
    <section class="card status-card" aria-labelledby="statusTitle">
      <h1 class="status-title" id="statusTitle">
        <span id="statusName">BIN-000</span> is <span id="statusWord">Online</span>
        <svg class="ic status-icon" id="statusIcon"><use href="#i-wifi"/></svg>
      </h1>
      <p class="status-sub" id="statusSub">&nbsp;</p>

      <div class="btn-row">
        <button class="btn btn-outline" id="btnChangeStatus" type="button" data-todo>Change Status</button>
        <button class="btn btn-solid" id="btnRequestPickup" type="button" disabled>Request Pickup</button>
      </div>

      <p class="field-label">Bin location</p>
      <div class="map-box">
        <div id="map"></div>
        <button class="layers-btn" type="button" aria-label="Map layers"><svg class="ic"><use href="#i-layers"/></svg></button>
        <button class="directions" type="button" data-todo>Get Directions <svg class="ic"><use href="#i-nav"/></svg></button>
      </div>
    </section>

    <div class="right">

      <!-- Tiles -->
      <div class="tiles">
        <section class="card tile" aria-label="Total deposit">
          <span class="tile-label">Total deposit</span>
          <div class="select-wrap">
            <select id="totalRange" aria-label="Total deposit period">
              <option value="today">Today</option>
              <option value="week">This Week</option>
              <option value="30d">Last 30 Days</option>
              <option value="all">All-time</option>
            </select>
            <svg class="ic"><use href="#i-chevron"/></svg>
          </div>
          <span class="mini-label">Weight</span>
          <strong class="mono value-md" id="totalWeight">-</strong>
          <span class="mini-label">Volume</span>
          <strong class="mono value-md" id="totalVolume">-</strong>
        </section>

        <section class="card tile capacity" aria-label="Capacity">
          <div class="capacity-text">
            <span class="tile-label">Capacity</span>
            <span class="cap-liters" id="capLiters">-</span>
            <strong class="cap-pct" id="capPct">-</strong>
            <span class="cap-weight" id="capWeight"></span>
          </div>
          <div class="gauge" aria-hidden="true"><div class="gauge-fill" id="gaugeFill"></div></div>
        </section>

        <div class="stack">
          <section class="card tile temp" aria-label="Temperature">
            <svg class="ic temp-icon"><use href="#i-thermo"/></svg>
            <div>
              <div class="mono value-md"><span id="tempValue">-</span> <small>&deg;C</small></div>
              <span class="mini-status" id="tempStatus">&nbsp;</span>
            </div>
          </section>
          <section class="card tile safe" aria-label="Safety">
            <span class="safe-badge"><svg class="ic"><use href="#i-shield"/></svg></span>
            <div>
              <span class="mini-status">Safe</span>
              <span class="check"><svg class="ic"><use href="#i-check"/></svg>Lid is closed</span>
              <span class="check"><svg class="ic"><use href="#i-check"/></svg>No leakages</span>
            </div>
          </section>
        </div>

        <section class="card tile sensor" aria-label="Sensor">
          <div class="sensor-head">
            <span class="tile-label">Sensor <svg class="ic"><use href="#i-sliders"/></svg></span>
            <span class="battery"><svg class="ic"><use href="#i-battery"/></svg>95%</span>
          </div>
          <span class="conn"><span class="dot conn-dot"></span><span id="connText">-</span></span>
          <strong class="mono sensor-name" id="sensorName">-</strong>
          <div class="sensor-foot">
            <div><span class="mini-label">Last comm</span><span class="mini-status" id="lastComm">-</span></div>
            <button class="icon-btn plain" type="button" aria-label="Refresh sensor"><svg class="ic"><use href="#i-refresh"/></svg></button>
          </div>
        </section>
      </div>

      <!-- Deposits + feedstock -->
      <div class="lower">
        <section class="card deposits" aria-labelledby="depTitle">
          <div class="card-head">
            <h2 id="depTitle">UCO Deposits</h2>
            <button class="icon-btn plain" type="button" aria-label="Open full deposit log" title="Full deposit log" data-todo><svg class="ic"><use href="#i-popout"/></svg></button>
          </div>

          <div class="tabs-row">
            <div class="tabs" role="tablist" aria-label="Deposit period">
              <button type="button" role="tab" data-range="30d" aria-selected="true">Last 30 Days</button>
              <button type="button" role="tab" data-range="week" aria-selected="false">This Week</button>
              <button type="button" role="tab" data-range="today" aria-selected="false">Today</button>
              <button type="button" role="tab" data-range="all" aria-selected="false">All-time</button>
            </div>
            <div class="cal-wrap">
              <button class="icon-btn cal-btn" id="calBtn" type="button" aria-label="Pick specific dates" aria-expanded="false"><svg class="ic"><use href="#i-calendar"/></svg></button>
              <div class="date-pop" id="datePop" hidden>
                <label>From <input type="date" id="dateFrom"></label>
                <label>To <input type="date" id="dateTo"></label>
                <div class="date-pop-actions">
                  <button class="btn btn-ghost btn-sm" id="dateClear" type="button">Clear</button>
                  <button class="btn btn-solid btn-sm" id="dateApply" type="button">Apply</button>
                </div>
              </div>
            </div>
          </div>

          <p class="range-note" id="rangeNote" hidden></p>
          <ul class="deposit-list" id="depositList" aria-live="polite"></ul>
        </section>

        <section class="card feedstock" aria-labelledby="feedTitle">
          <span class="tile-label">Feedstock assessment</span>
          <h2 id="feedTitle">Predicted Parameters</h2>
          <p class="feed-desc">Expected biodiesel conversion metrics based on standard UCO feedstock processing.</p>

          <div class="metric">
            <span class="metric-label">Current water content</span>
            <strong class="mono value-md" id="waterContent">-</strong>
          </div>
          <div class="metric-pair">
            <div class="metric">
              <span class="metric-label">Initial FFA</span>
              <strong class="mono value-md" id="ffaInitial">-</strong>
              <small id="ffaBasis1">per 20.0 kg</small>
            </div>
            <div class="metric">
              <span class="metric-label">Post-treatment FFA</span>
              <strong class="mono value-md" id="ffaPost">-</strong>
              <small id="ffaBasis2">per 20.0 kg</small>
            </div>
          </div>

          <div class="fame">
            <span class="fame-title">UCO-FAME Output</span>
            <div class="fame-values">
              <div><span class="fame-label">Weight</span><strong class="mono" id="fameWeight">-</strong></div>
              <div><span class="fame-label">Volume</span><strong class="mono" id="fameVolume">-</strong></div>
            </div>
            <div class="fame-foot">
              <em id="fameNote">* Approximated yield per 20.0 kg of raw UCO feedstock</em>
              <button class="btn-light" type="button" data-todo>See Batches <svg class="ic"><use href="#i-arrow"/></svg></button>
            </div>
          </div>
        </section>
      </div>

    </div>
  </div>
</main>

<!-- Request Pickup modal -->
<div class="modal" id="pickupModal" hidden>
  <div class="modal-panel" role="dialog" aria-modal="true" aria-labelledby="pickupTitle">
    <div class="modal-head">
      <span class="modal-icon"><svg class="ic"><use href="#i-truck"/></svg></span>
      <h2 id="pickupTitle">Request Pickup</h2>
      <button class="icon-btn plain" id="pickupClose" type="button" aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    </div>

    <div class="pickup-summary">
      <div>
        <strong class="mono" id="pkBin">-</strong>
        <span class="pk-loc"><svg class="ic"><use href="#i-pin"/></svg><span id="pkLoc">-</span></span>
      </div>
      <div class="pk-load">
        <span id="pkLoad">-</span>
        <strong class="mono" id="pkWeight">-</strong>
      </div>
    </div>

    <div class="form-row">
      <label class="field">
        <span>Priority Level</span>
        <span class="select-wrap select-wrap-lg">
          <select id="pkPriority">
            <option value="standard">Standard</option>
            <option value="high">High</option>
            <option value="urgent">Urgent</option>
          </select>
          <svg class="ic"><use href="#i-chevron"/></svg>
        </span>
      </label>
      <label class="field">
        <span>Preferred Collection Time</span>
        <input type="datetime-local" id="pkTime">
      </label>
    </div>

    <label class="field">
      <span>Instructions (Optional)</span>
      <textarea id="pkNotes" rows="3" maxlength="500" placeholder="Access gate details or container handling preferences..."></textarea>
    </label>
    <p class="form-error" id="pkError" role="alert" hidden></p>

    <div class="modal-actions">
      <button class="btn btn-cancel" id="pickupCancel" type="button">Cancel</button>
      <button class="btn btn-confirm" id="pickupConfirm" type="button">Confirm</button>
    </div>
  </div>
</div>


<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script src="../assets/js/admin-shell.js"></script>
<script src="../assets/js/bin-monitoring.js"></script>
</body>
</html>
