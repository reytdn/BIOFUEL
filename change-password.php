<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/roles.php';

header('Cache-Control: no-store');

$error = null;
$done  = false;

try {
    $user = current_user();      // deliberately not require_user_page(): this page is where a forced change is completed
    if ($user === null) {
        header('Location: login.php');
        exit;
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $current = (string) ($_POST['current_password'] ?? '');
        $new     = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $stmt = db()->prepare('SELECT password_hash, (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked FROM user_credentials WHERE credential_id = ?');
        $stmt->execute([$user['id']]);
        $row = $stmt->fetch();

        if (!verify_csrf((string) ($_POST['csrf'] ?? ''))) {
            $error = 'Your page expired. Please try again.';
        } elseif (!$row || (int) $row['is_locked'] === 1) {
            $error = 'Too many failed attempts. Please try again in a few minutes.';
        } elseif (!password_verify($current, $row['password_hash'])) {
            record_failed_login($user['id']);
            $error = 'The ' . ($user['must_change'] ? 'temporary' : 'current') . ' password is not correct.';
        } elseif (($passwordError = validate_password($new, $confirm)) !== null) {
            $error = $passwordError;
        } elseif (password_verify($new, $row['password_hash'])) {
            $error = 'Choose a password that is different from the current one.';
        } else {
            set_account_password($user['id'], $new, false, null, 'password_changed');
            // Every other session of this account is now signed out; this one stays.
            $_SESSION['sv'] = account_session_version($user['id']);
            session_regenerate_id(true);
            $done = true;
        }
    }
} catch (PDOException $e) {
    error_log('[BioLoop] ' . $e->getMessage());
    $error = 'Cannot reach the database.' . (APP_DEBUG ? ' (' . $e->getMessage() . ')' : '');
}

$forced = $user['must_change'] ?? false;
$home   = ROLE_HOME[$user['level'] ?? 'donor'];
$csrf   = csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Change password | BioLoop</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="holding">
  <main class="cp-card">
    <?php if ($done): ?>
      <h1>Password updated</h1>
      <p class="cp-sub">Your new password is active. Other devices that were signed in have been signed out.</p>
      <a class="btn-primary btn-lg cp-link" href="<?= h($home) ?>">Continue</a>
    <?php else: ?>
      <h1><?= $forced ? 'Choose a new password' : 'Change password' ?></h1>
      <p class="cp-sub">
        <?= $forced ? 'An administrator gave you a temporary password. Set your own to continue.' : 'Signed in as ' . h($user['email'] ?? '') . '.' ?>
      </p>

      <form method="post" action="change-password.php" class="cp-form">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <div class="field">
          <label for="cur"><?= $forced ? 'TEMPORARY PASSWORD' : 'CURRENT PASSWORD' ?></label>
          <input id="cur" name="current_password" type="password" autocomplete="current-password" required autofocus>
        </div>
        <div class="field">
          <label for="new">NEW PASSWORD</label>
          <input id="new" name="new_password" type="password" autocomplete="new-password" required>
        </div>
        <div class="field">
          <label for="new2">CONFIRM NEW PASSWORD</label>
          <input id="new2" name="confirm_password" type="password" autocomplete="new-password" required>
        </div>
        <p class="hint"><?= PASSWORD_MIN_LENGTH ?> to <?= PASSWORD_MAX_LENGTH ?> characters.</p>
        <?php if ($error): ?><p class="form-error" role="alert"><?= h($error) ?></p><?php endif; ?>
        <button type="submit" class="btn-primary btn-lg">Update password</button>
      </form>

      <?php if ($forced): ?>
        <form method="post" action="logout.php" class="cp-alt">
          <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
          <button type="submit" class="link-btn link-btn-sm">Log out instead</button>
        </form>
      <?php else: ?>
        <p class="cp-alt"><a class="link-btn link-btn-sm" href="<?= h($home) ?>">Cancel</a></p>
      <?php endif; ?>
    <?php endif; ?>
  </main>
</body>
</html>
