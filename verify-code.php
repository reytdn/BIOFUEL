<?php
/** First login: enter the 6-digit code that was emailed. Reached only after a correct password. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/login_codes.php';

header('Cache-Control: no-store');
start_session();

if ($user = current_user()) {
    header('Location: ' . ROLE_HOME[$user['level']]);
    exit;
}

$error = null;
try {
    $pending = pending_login();   // null when there is no password-checked login waiting
    if ($pending === null) {
        header('Location: login.php');
        exit;
    }
    $id = (int) $pending['credential_id'];

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $action = (string) ($_POST['action'] ?? 'verify');
        if (!verify_csrf((string) ($_POST['csrf'] ?? ''))) {
            $error = 'Your page expired. Please try again.';
        } elseif ($action === 'cancel') {
            $role = $pending['access_level'];
            destroy_session();
            header('Location: login.php?role=' . $role);
            exit;
        } elseif ($action === 'resend') {
            $_SESSION['code_status'] = issue_login_code($id, $pending['email']);
            header('Location: verify-code.php');   // so refreshing the page does not send again
            exit;
        } else {
            $code  = preg_replace('/\D/', '', (string) ($_POST['code'] ?? ''));
            $error = check_login_code($id, $code);
            if ($error === null) {
                complete_login($pending);
                header('Location: ' . ROLE_HOME[$pending['access_level']]);
                exit;
            }
        }
    }
    $row = login_code_row($id);
} catch (PDOException $e) {
    error_log('[BioLoop] ' . $e->getMessage());
    http_response_code(500);
    exit('Cannot reach the database. Check that database/migrate_signup_verify.sql has been imported.');
}

$status = (string) ($_SESSION['code_status'] ?? '');
$left   = $row ? (int) $row['seconds_left'] : 0;
$wait   = $row ? max(0, LOGIN_CODE_RESEND_SECONDS - (int) $row['age']) : 0;
$csrf   = csrf_token();
$email  = mask_email($pending['email']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Enter your code | BioLoop</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="holding">
  <main class="cp-card">
    <h1>Check your email</h1>
    <?php if ($status === 'failed'): ?>
      <p class="form-error" role="alert">We could not send the code to <?= h($email) ?>. Try "Send a new code", or contact your admin.</p>
    <?php elseif ($status === 'logged'): ?>
      <p class="cp-sub">Development mode: email is not set up yet, so the code for <?= h($email) ?> was saved in <b>storage/mail-outbox.php</b>.</p>
    <?php else: ?>
      <p class="cp-sub" role="status">A 6-digit code was sent to <b><?= h($email) ?></b>. Check your inbox and spam folder.</p>
    <?php endif; ?>

    <form method="post" action="verify-code.php" class="cp-form">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="action" value="verify">
      <div class="field">
        <label for="code">LOGIN CODE</label>
        <input id="code" name="code" class="code-input" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" required autofocus placeholder="000000">
      </div>
      <p class="hint" id="expiry" data-left="<?= $left ?>"><?= $left > 0 ? 'Code expires in ' . gmdate('i:s', $left) : 'This code has expired. Send a new one.' ?></p>
      <?php if ($error): ?><p class="form-error" role="alert"><?= h($error) ?></p><?php endif; ?>
      <button type="submit" class="btn-primary btn-lg" id="verifyBtn">Verify and log in</button>
    </form>

    <div class="code-alt">
      <form method="post" action="verify-code.php">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="resend">
        <button type="submit" class="link-btn link-btn-sm" id="resendBtn" data-wait="<?= $wait ?>">Send a new code</button>
      </form>
      <form method="post" action="verify-code.php">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="action" value="cancel">
        <button type="submit" class="muted-btn">Back to login</button>
      </form>
    </div>
  </main>
  <script src="assets/js/verify-code.js"></script>
</body>
</html>
