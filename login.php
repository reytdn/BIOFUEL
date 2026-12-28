<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/roles.php';

header('Cache-Control: no-store');

$roles = login_roles();
$key   = (string) ($_GET['role'] ?? 'donor');
if (!isset($roles[$key])) {
    header('Location: login.php?role=donor');   // /login has no screen of its own: default to the donor login
    exit;
}
$role = $roles[$key];
$isRegister = $isRegister ?? false;   // register.php sets this
if ($isRegister && !$role['allowRequestAccess']) {
    header('Location: login.php?role=' . $key);
    exit;
}

$error        = null;
$email        = '';
$selectedAff  = 0;
$affiliations = [];
$requestAffs  = [];

try {
    start_session();

    if ($user = current_user()) {
        header('Location: ' . ROLE_HOME[$user['level']]);
        exit;
    }

    $affiliations = $key === 'operator' ? [] : affiliation_options($key);
    // Operators have a single automatic affiliation, so their request form has no dropdown.
    $requestAffs  = ($role['allowRequestAccess'] && $key !== 'operator') ? affiliation_options($key) : [];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $email       = trim(strtolower((string) ($_POST['email'] ?? '')));
        $selectedAff = (int) ($_POST['affiliation'] ?? 0);

        if (!verify_csrf((string) ($_POST['csrf'] ?? ''))) {
            $error = 'Your page expired. Please try again.';
        } elseif ($key !== 'operator' && $selectedAff === 0) {
            $error = 'Choose your affiliation.';
        } else {
            $error = attempt_login($email, (string) ($_POST['password'] ?? ''), $key, $selectedAff);
            if ($error === null) {
                header('Location: ' . (isset($_SESSION['pending_uid']) ? 'verify-code.php' : ROLE_HOME[$key]));
                exit;
            }
        }
    }
} catch (PDOException $e) {
    error_log('[BioLoop] ' . $e->getMessage());
    $error = 'Cannot reach the database. Check that MySQL is running and that the tables are imported.'
           . (APP_DEBUG ? ' (' . $e->getMessage() . ')' : '');
}

$icons = ['donor' => 'i-droplet', 'admin' => 'i-shield', 'operator' => 'i-wrench', 'adviser' => 'i-eye'];
$icon  = $icons[$key];
$csrf  = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= h($role['heading']) ?> | BioLoop</title>
  <meta name="csrf-token" content="<?= h($csrf) ?>">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body<?= $isRegister ? ' class="register"' : '' ?>>

<svg class="sprite" width="0" height="0" aria-hidden="true">
  <symbol id="i-mark" viewBox="0 0 24 24"><path d="M20 12a8 8 0 1 1-4-6.9"/><path d="M12 8c2 1 3 3 2 5s-3 2-4 1"/></symbol>
  <symbol id="i-droplet" viewBox="0 0 24 24"><path d="M12 22a7 7 0 0 0 7-7c0-2-1-3.9-3-5.5s-3.5-4-4-6.5c-.5 2.5-2 4.9-4 6.5C6 11.1 5 13 5 15a7 7 0 0 0 7 7z"/></symbol>
  <symbol id="i-shield" viewBox="0 0 24 24"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/></symbol>
  <symbol id="i-wrench" viewBox="0 0 24 24"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></symbol>
  <symbol id="i-eye" viewBox="0 0 24 24"><path d="M2.06 12.35a1 1 0 0 1 0-.7 10.75 10.75 0 0 1 19.88 0 1 1 0 0 1 0 .7 10.75 10.75 0 0 1-19.88 0"/><circle cx="12" cy="12" r="3"/></symbol>
  <symbol id="i-check" viewBox="0 0 24 24"><path d="M20 6 9 17l-5-5"/></symbol>
  <symbol id="i-lock" viewBox="0 0 24 24"><rect width="18" height="11" x="3" y="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></symbol>
  <symbol id="i-chevron" viewBox="0 0 24 24"><path d="m6 9 6 6 6-6"/></symbol>
  <symbol id="i-chevron-right" viewBox="0 0 24 24"><path d="m9 18 6-6-6-6"/></symbol>
  <symbol id="i-x" viewBox="0 0 24 24"><path d="M18 6 6 18M6 6l12 12"/></symbol>
  <symbol id="i-key" viewBox="0 0 24 24"><circle cx="7.5" cy="15.5" r="5.5"/><path d="m21 2-9.6 9.6"/><path d="m15.5 7.5 3 3L22 7l-3-3"/></symbol>
  <symbol id="i-user-plus" viewBox="0 0 24 24"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/></symbol>
  <symbol id="i-lifebuoy" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><circle cx="12" cy="12" r="4"/><path d="m4.93 4.93 4.24 4.24M14.83 9.17l4.24-4.24M14.83 14.83l4.24 4.24M9.17 14.83l-4.24 4.24"/></symbol>
  <symbol id="i-mail" viewBox="0 0 24 24"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></symbol>
  <symbol id="i-phone" viewBox="0 0 24 24"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></symbol>
  <symbol id="i-circle-check" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/></symbol>
  <symbol id="i-shield-small" viewBox="0 0 24 24"><path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/></symbol>
</svg>

<main class="login">

  <!-- Left: role description -->
  <aside class="aside">
    <div class="aside-brand">
      <span class="brand-circle"><svg class="ic"><use href="#i-mark"/></svg></span>
      <span class="brand-name">BioLoop</span>
    </div>

    <div class="aside-body">
      <p class="aside-role"><?= h($role['roleName']) ?></p>
      <h2><?= h($role['tagline']) ?></h2>
      <p class="aside-who"><?= h($role['who']) ?></p>

      <p class="aside-label">WHAT YOU CAN DO</p>
      <ul class="can-list">
        <?php foreach ($role['can'] as $item): ?>
          <li><span class="can-check"><svg class="ic"><use href="#i-check"/></svg></span><span><?= h($item) ?></span></li>
        <?php endforeach; ?>
      </ul>

      <?php if ($role['cannot']): ?>
        <div class="cannot">
          <span class="cannot-icon"><svg class="ic"><use href="#i-lock"/></svg></span>
          <span><b>Not available:</b> <?= h($role['cannot']) ?></span>
        </div>
      <?php endif; ?>
    </div>

    <p class="aside-foot">NU Bacolod Incorporated and University of Negros Occidental &ndash; Recoletos</p>
  </aside>

  <!-- Right: form -->
  <section class="panel">
    <div class="panel-top">
      <div class="panel-brand">
        <span class="brand-circle brand-circle-sm"><svg class="ic"><use href="#i-mark"/></svg></span>
        <span class="brand-name brand-name-sm">BioLoop</span>
      </div>
      <button type="button" class="link-btn" data-open="help">Need help?</button>
    </div>

    <div class="panel-main">
      <div class="form-wrap">
<?php if ($isRegister): ?>
        <div class="eyebrow">
          <span class="eyebrow-icon"><svg class="ic"><use href="#i-user-plus"/></svg></span>
          <span><?= h($role['eyebrow']) ?></span>
        </div>
        <h1>Create account</h1>
        <p class="subtitle">The admin reviews every request before creating your <?= h($role['roleName']) ?> account.</p>
        <form class="login-form" id="accessForm" data-role="<?= h($key) ?>" novalidate>
      <div class="grid-2">
        <div class="field"><label for="req-first">FIRST NAME</label><input id="req-first" name="first_name" maxlength="60" autocomplete="given-name"></div>
        <div class="field"><label for="req-middle">MIDDLE NAME (OPTIONAL)</label><input id="req-middle" name="middle_name" maxlength="60" autocomplete="additional-name"></div>
        <div class="field"><label for="req-last">LAST NAME</label><input id="req-last" name="last_name" maxlength="60" autocomplete="family-name"></div>
        <div class="field">
          <label for="req-suffix">SUFFIX (OPTIONAL)</label>
          <div class="select">
            <select id="req-suffix" name="suffix">
              <option value="">None</option>
              <?php foreach (SUFFIX_OPTIONS as $s): ?><option value="<?= h($s) ?>"><?= h($s) ?></option><?php endforeach; ?>
            </select>
            <svg class="ic"><use href="#i-chevron"/></svg>
          </div>
        </div>
      </div>
      <?php if ($key === 'donor'): ?>
      <div class="field">
        <label for="req-contact">CONTACT NUMBER</label>
        <input id="req-contact" name="contact_number" type="tel" maxlength="20" autocomplete="tel" placeholder="0917 123 4567">
      </div>
      <p class="hint">This sign-up is for individuals. Schools, restaurants and stalls: ask the admin to add your account.</p>
      <?php elseif ($key !== 'operator'): ?>
      <div class="field">
        <label for="req-aff">AFFILIATION</label>
        <div class="select">
          <select id="req-aff" name="affiliation_id">
            <option value="">Select your affiliation</option>
            <?php foreach ($requestAffs as $a): ?><option value="<?= (int) $a['id'] ?>"><?= h($a['name']) ?></option><?php endforeach; ?>
          </select>
          <svg class="ic"><use href="#i-chevron"/></svg>
        </div>
      </div>
      <?php endif; ?>
      <div class="field"><label for="req-email">EMAIL</label><input id="req-email" name="email" type="email" maxlength="190" autocomplete="email" placeholder="<?= h($role['emailPlaceholder']) ?>"></div>
      <div class="grid-2">
        <div class="field"><label for="req-pw">PASSWORD</label><input id="req-pw" name="password" type="password" autocomplete="new-password"></div>
        <div class="field"><label for="req-pw2">CONFIRM PASSWORD</label><input id="req-pw2" name="confirm_password" type="password" autocomplete="new-password"></div>
      </div>
      <p class="hint">At least <?= PASSWORD_MIN_LENGTH ?> characters.</p>
      <p class="form-error" data-error hidden role="alert"></p>
      <button type="submit" class="btn-primary btn-lg">Send request</button>
    </form>
        <div class="form-foot">
          <a class="link-btn link-btn-sm" style="text-decoration:none" href="login.php?role=<?= h($key) ?>">Back to login</a>
        </div>
<?php else: ?>
        <div class="eyebrow">
          <span class="eyebrow-icon"><svg class="ic"><use href="#<?= h($icon) ?>"/></svg></span>
          <span><?= h($role['eyebrow']) ?></span>
        </div>
        <h1><?= h($role['heading']) ?></h1>
        <p class="subtitle"><?= h($role['subtitle']) ?></p>

        <form method="post" action="login.php?role=<?= h($key) ?>" class="login-form" id="loginForm">
          <input type="hidden" name="csrf" value="<?= h($csrf) ?>">

          <div class="field">
            <label for="email">EMAIL</label>
            <input id="email" name="email" type="email" autocomplete="email" required
                   value="<?= h($email) ?>" placeholder="<?= h($role['emailPlaceholder']) ?>">
          </div>

          <?php if ($key !== 'operator'): ?>
            <div class="field">
              <label for="affiliation">AFFILIATION</label>
              <div class="select">
                <select id="affiliation" name="affiliation" required>
                  <option value="" disabled <?= $selectedAff === 0 ? 'selected' : '' ?>>Select your affiliation</option>
                  <?php foreach ($affiliations as $a): ?>
                    <option value="<?= (int) $a['id'] ?>" <?= $selectedAff === $a['id'] ? 'selected' : '' ?>><?= h($a['name']) ?></option>
                  <?php endforeach; ?>
                </select>
                <svg class="ic"><use href="#i-chevron"/></svg>
              </div>
            </div>
          <?php endif; ?>

          <div class="field">
            <div class="label-row">
              <label for="password">PASSWORD</label>
              <button type="button" class="link-btn link-btn-sm" data-open="forgot">Forgot password?</button>
            </div>
            <input id="password" name="password" type="password" autocomplete="current-password" required placeholder="Enter your password">
          </div>

          <?php if ($role['note']): ?>
            <div class="note"><svg class="ic"><use href="#i-shield-small"/></svg><span><?= h($role['note']) ?></span></div>
          <?php endif; ?>

          <?php if ($error): ?>
            <p class="form-error" role="alert"><?= h($error) ?></p>
          <?php endif; ?>

          <button type="submit" class="btn-primary btn-lg">Log In</button>
        </form>

        <div class="form-foot">
          <?php if ($role['allowRequestAccess']): ?>
            <a class="link-btn link-btn-sm" style="text-decoration:none" href="register.php?role=<?= h($key) ?>">No Account Yet? Click Here <span aria-hidden="true" style="font-size:2em;line-height:1;vertical-align:-0.1em;margin-left:6px">&larr;</span></a>
          <?php endif; ?>

          <div class="switch">
            <button type="button" class="muted-btn" id="switchBtn" aria-expanded="false">
              Switch role <svg class="ic"><use href="#i-chevron"/></svg>
            </button>
            <ul class="switch-menu" id="switchMenu" hidden>
              <?php foreach ($roles as $k => $r): if ($k === $key) continue; ?>
                <li><a href="login.php?role=<?= h($k) ?>"><svg class="ic"><use href="#<?= h($icons[$k]) ?>"/></svg><?= h($r['roleName']) ?></a></li>
              <?php endforeach; ?>
            </ul>
          </div>
        </div>
<?php endif; ?>
      </div>
    </div>
  </section>
</main>

<!-- ============ Windows ============ -->

<div class="modal" id="modal-help" hidden>
  <div class="dialog" role="dialog" aria-modal="true" aria-label="How can we help?">
    <button type="button" class="dialog-close" data-close aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    <span class="dialog-icon"><svg class="ic"><use href="#i-lifebuoy"/></svg></span>
    <h2>How can we help?</h2>
    <div class="help-list">
      <button type="button" class="help-row" id="tipsBtn" aria-expanded="false">
        <span class="help-ico"><svg class="ic"><use href="#i-key"/></svg></span>
        <span class="help-text"><b>Logging in?</b><small>Password and account problems</small></span>
        <svg class="ic help-chevron"><use href="#i-chevron-right"/></svg>
      </button>
      <div class="tips" id="tips" hidden>
        <p>Use the same email you registered with, the login for your role (<?= h($role['roleName']) ?>) and your own affiliation.</p>
        <div class="tips-links">
          <button type="button" class="link-btn link-btn-sm" data-open="forgot">Reset my password</button>
          <?php if ($role['allowRequestAccess']): ?>
            <a class="link-btn link-btn-sm" style="text-decoration:none" href="register.php?role=<?= h($key) ?>">No Account Yet? Click Here <span aria-hidden="true" style="font-size:2em;line-height:1;vertical-align:-0.1em;margin-left:6px">&larr;</span></a>
          <?php endif; ?>
        </div>
      </div>

      <?php if (SUPPORT_EMAIL !== ''): ?>
        <a class="help-row" href="mailto:<?= h(SUPPORT_EMAIL) ?>?subject=<?= rawurlencode('BioLoop login help') ?>">
          <span class="help-ico"><svg class="ic"><use href="#i-mail"/></svg></span>
          <span class="help-text"><b>Email support</b><small><?= h(SUPPORT_EMAIL) ?></small></span>
          <svg class="ic help-chevron"><use href="#i-chevron-right"/></svg>
        </a>
      <?php else: ?>
        <div class="help-row is-off">
          <span class="help-ico"><svg class="ic"><use href="#i-mail"/></svg></span>
          <span class="help-text"><b>Email support</b><small>Not set up yet</small></span>
        </div>
      <?php endif; ?>

      <?php if (SUPPORT_PHONE !== ''): ?>
        <a class="help-row" href="tel:<?= h(preg_replace('/\s+/', '', SUPPORT_PHONE)) ?>">
          <span class="help-ico"><svg class="ic"><use href="#i-phone"/></svg></span>
          <span class="help-text"><b>Call the team</b><small><?= h(SUPPORT_PHONE) ?></small></span>
          <svg class="ic help-chevron"><use href="#i-chevron-right"/></svg>
        </a>
      <?php else: ?>
        <div class="help-row is-off">
          <span class="help-ico"><svg class="ic"><use href="#i-phone"/></svg></span>
          <span class="help-text"><b>Call the team</b><small>Not set up yet</small></span>
        </div>
      <?php endif; ?>
    </div>
    <div class="dialog-actions"><button type="button" class="btn-primary" data-close>Close</button></div>
  </div>
</div>

<div class="modal" id="modal-forgot" hidden>
  <div class="dialog" role="dialog" aria-modal="true" aria-label="Reset your password">
    <button type="button" class="dialog-close" data-close aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    <span class="dialog-icon"><svg class="ic"><use href="#i-key"/></svg></span>
    <h2>Reset your password</h2>
    <p class="dialog-text">Enter your email and we will pass your request to the admin.</p>
    <form id="forgotForm" novalidate>
      <div class="field">
        <label for="forgot-email">EMAIL</label>
        <input id="forgot-email" name="email" type="email" autocomplete="email" placeholder="<?= h($role['emailPlaceholder']) ?>">
      </div>
      <p class="form-error" data-error hidden role="alert"></p>
      <div class="dialog-actions">
        <button type="button" class="btn-secondary" data-close>Back to login</button>
        <button type="submit" class="btn-primary">Send request</button>
      </div>
    </form>
  </div>
</div>

<div class="modal" id="modal-forgot-sent" hidden>
  <div class="dialog" role="dialog" aria-modal="true" aria-label="Reset requested">
    <button type="button" class="dialog-close" data-close aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    <span class="dialog-icon"><svg class="ic"><use href="#i-circle-check"/></svg></span>
    <h2>Reset requested</h2>
    <p class="dialog-text">If an account exists for <b data-sent-email></b>, the admin has been notified and will give you a new password.</p>
    <div class="dialog-actions"><button type="button" class="btn-primary" data-close>Back to login</button></div>
  </div>
</div>

<?php if ($role['allowRequestAccess']): ?>
<div class="modal" id="modal-access-sent" hidden>
  <div class="dialog" role="dialog" aria-modal="true" aria-label="Request sent">
    <button type="button" class="dialog-close" data-close aria-label="Close"><svg class="ic"><use href="#i-x"/></svg></button>
    <span class="dialog-icon"><svg class="ic"><use href="#i-circle-check"/></svg></span>
    <h2>Request sent</h2>
    <p class="dialog-text">The admin will review your request. Once it is approved, log in with <b data-sent-email></b> and the password you chose<?= $key === 'donor' ? ', choosing <b>Individual</b> as your affiliation' : '' ?>. At your first login we email you a 6-digit code.</p>
    <div class="dialog-actions"><a class="btn-primary" style="display:grid;place-items:center;text-decoration:none" href="login.php?role=<?= h($key) ?>">Back to login</a></div>
  </div>
</div>
<?php endif; ?>

<script src="assets/js/login.js"></script>
</body>
</html>
