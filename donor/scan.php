<?php
require_once __DIR__ . '/../includes/auth.php';
$user    = require_role_page('donor');
$title   = 'Scan bin QR';
$active  = 'dashboard';
$scripts = ['donor-common.js', 'donor-scan.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading">
    <div><h1>Scan bin QR</h1><p class="muted">Scan the QR code on the SmartBin, then pour in your used oil. <span class="live" id="live">Connecting…</span></p></div>
    <div class="heading-actions"><a class="btn soft" href="dashboard.php">Cancel</a></div>
  </div>

  <div class="grid two">
    <section class="card">
      <div class="camera">
        <video id="video" muted playsinline hidden></video>
        <div class="camera-idle" id="idle"><svg class="ic"><use href="#i-qr"/></svg><b>Point your camera at the QR code</b><small>The QR code selects the bin for you.</small></div>
      </div>
      <p><button type="button" class="btn" id="camBtn">Start camera</button> <span class="muted" id="camNote"></span></p>
      <form id="depositForm" class="form-line" novalidate>
        <label>SMART BIN<select name="bin_code" id="binSelect"></select></label>
        <button type="submit" class="btn soft">Confirm scan</button>
      </form>
      <p class="error" id="formError" role="alert" hidden></p>
    </section>
    <section class="card">
      <h2>How a deposit works</h2>
      <ol class="steps"><li><b>Scan the QR</b><small>Each SmartBin has its own code.</small></li><li><b>Pour in your oil</b><small>The SmartBin measures the volume for you.</small></li><li><b>Get your BioPoints</b><small>An operator matches your scan with what the bin detected, then points appear here automatically.</small></li></ol>
    </section>
  </div>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
