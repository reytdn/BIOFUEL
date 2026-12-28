<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/login_codes.php';

/* ---------- Sessions ---------- */

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

    ini_set('session.use_strict_mode', '1');
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => 0,          // cookie disappears when the browser closes
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,       // JavaScript can't read it
        'samesite' => 'Lax',
    ]);
    session_start();
}

function destroy_session(): void
{
    start_session();
    $_SESSION = [];
    $p = session_get_cookie_params();
    setcookie(session_name(), '', [
        'expires'  => time() - 3600,
        'path'     => $p['path'],
        'secure'   => $p['secure'],
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

/* ---------- CSRF ---------- */

function csrf_token(): string
{
    start_session();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function verify_csrf(string $token): bool
{
    start_session();
    return !empty($_SESSION['csrf']) && $token !== '' && hash_equals($_SESSION['csrf'], $token);
}

/* ---------- Current user ---------- */

/**
 * The signed-in user (any role), or null. Checks the database on every request so a
 * deactivated account is signed out immediately, and applies the idle timeout.
 * Keys: id (credential_id), code (account code), email, level, first_name, middle_name, last_name, suffix, affiliation,
 *       display_name ("Maria Reyes"), full_name, initials ("MR")
 */
function current_user(): ?array
{
    start_session();

    $id = $_SESSION['uid'] ?? null;      // credential_id of the signed-in account
    if (!is_int($id) || $id < 1) {
        return null;
    }

    $last = (int) ($_SESSION['last_seen'] ?? 0);
    if ($last > 0 && time() - $last > SESSION_IDLE_SECONDS) {
        destroy_session();
        return null;
    }

    $stmt = db()->prepare('SELECT credential_id, email, access_level, must_change_password, session_version FROM user_credentials WHERE credential_id = ? AND is_active = 1');
    $stmt->execute([$id]);
    $cred = $stmt->fetch();

    // A password reset/change raises session_version, which signs the account out everywhere else.
    if ($cred && (int) $cred['session_version'] !== (int) ($_SESSION['sv'] ?? 0)) {
        destroy_session();
        return null;
    }

    $profile = $cred ? load_profile($cred['access_level'], (int) $cred['credential_id']) : null;

    if (!$cred || !$profile) {
        destroy_session();
        return null;
    }

    // Background refreshes (X-Live header) must not count as activity, or an
    // unattended screen would never reach the idle timeout.
    if (empty($_SERVER['HTTP_X_LIVE'])) {
        $_SESSION['last_seen'] = time();
    }

    return [
        'id'           => (int) $cred['credential_id'],   // surrogate key: use it for database work
        'code'         => $profile['account_code'],       // readable ID such as ADM-MR26001: show this one
        'email'        => $cred['email'],
        'level'        => $cred['access_level'],
        'first_name'   => $profile['first_name'],
        'middle_name'  => $profile['middle_name'],
        'last_name'    => $profile['last_name'],
        'suffix'       => $profile['suffix'],
        'affiliation'  => $profile['affiliation_name'],
        'display_name' => $profile['first_name'] . ' ' . $profile['last_name'],
        'full_name'    => make_full_name($profile['first_name'], $profile['middle_name'], $profile['last_name'], $profile['suffix']),
        'initials'     => make_initials($profile['first_name'], $profile['last_name']),
        'must_change'  => (int) $cred['must_change_password'] === 1,   // an admin reset the password: change it first
    ];
}

/** Any signed-in role. $base is the path from the current page to the app root ('' or '../'). */
function require_user_page(string $base = '', string $loginRole = ''): array
{
    header('Cache-Control: no-store'); // the back button shouldn't show a page after logout
    $user = current_user();
    if ($user === null) {
        header('Location: ' . $base . 'login.php' . ($loginRole !== '' ? '?role=' . $loginRole : ''));
        exit;
    }
    if ($user['must_change']) {
        header('Location: ' . $base . 'change-password.php');   // temporary password: choose a new one before anything else
        exit;
    }
    return $user;
}

/** Admin-only pages (they live in /admin, hence '../'). Other roles are sent to their own home. */
function require_admin_page(string $base = '../'): array
{
    $user = require_user_page($base, 'admin');
    if ($user['level'] !== 'admin') {
        header('Location: ' . $base . ROLE_HOME[$user['level']]);
        exit;
    }
    return $user;
}

/** Admin-only JSON endpoints: 401 when signed out, 403 for other roles. Call inside run_api(). */
function require_admin_api(): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Not signed in.', 401);
    }
    if ($user['level'] !== 'admin') {
        json_error('Admin access only.', 403);
    }
    refuse_until_password_changed($user);
    return $user;
}

/** Endpoints shared by several roles, e.g. admins and operators both creating pickup requests. */
function require_roles_api(array $levels): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Not signed in.', 401);
    }
    if (!in_array($user['level'], $levels, true)) {
        json_error('Your role cannot do this.', 403);
    }
    refuse_until_password_changed($user);
    return $user;
}

function refuse_until_password_changed(array $user): void
{
    if ($user['must_change']) {
        json_error('Change your temporary password first.', 403, ['code' => 'password_change_required']);
    }
}

/** Donor / operator pages (they live in /donor and /operator). */
function require_role_page(string $level, string $base = '../'): array
{
    $user = require_user_page($base, $level);
    if ($user['level'] !== $level) {
        header('Location: ' . $base . ROLE_HOME[$user['level']]);
        exit;
    }
    return $user;
}

/** Donor / operator JSON endpoints. Releases the session lock so polling never blocks other requests. */
function require_role_api(string $level): array
{
    $user = current_user();
    if ($user === null) {
        json_error('Not signed in.', 401);
    }
    if ($user['level'] !== $level) {
        json_error(ucfirst($level) . ' access only.', 403);
    }
    refuse_until_password_changed($user);
    return $user;
}

/** For POST endpoints: checks method + CSRF token and returns the decoded JSON body. */
function post_input(): array
{
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('Use POST.', 405);
    }
    if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        json_error('Your page expired. Reload it and try again.', 403);
    }
    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        json_error('Invalid request.', 400);
    }
    return $in;
}

/* ---------- Login ---------- */

function article_for(string $word): string
{
    return preg_match('/^[AEIOUaeiou]/', $word) ? 'an' : 'a';
}

/**
 * $roleKey is the login page being used (admin|operator|adviser|donor).
 * $affiliationId is the dropdown choice (ignored for operators, whose affiliation is automatic).
 * Returns an error message, or null when the login succeeded.
 */
function attempt_login(string $email, string $password, string $roleKey, int $affiliationId): ?string
{
    $generic = 'Incorrect email or password.';

    if ($email === '' || $password === '' || !isset(ROLE_TABLE[$roleKey])) {
        return $generic;
    }

    $pdo  = db();
    $stmt = $pdo->prepare(
        'SELECT credential_id, email, password_hash, access_level, is_active, session_version, needs_code,
                (locked_until IS NOT NULL AND locked_until > NOW()) AS is_locked
           FROM user_credentials WHERE email = ? LIMIT 1'
    );
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if (!$row) {
        // Spend the same time as a real check so response time doesn't reveal which emails exist.
        static $dummy = null;
        $dummy ??= password_hash('bioloop-dummy-password', PASSWORD_DEFAULT);
        password_verify($password, $dummy);
        return $generic;
    }

    if ((int) $row['is_locked'] === 1) {
        return 'Too many failed attempts. Please try again in a few minutes.';
    }

    $ok = password_verify($password, $row['password_hash']) && (int) $row['is_active'] === 1;

    if (!$ok) {
        record_failed_login((int) $row['credential_id']);
        return $generic;
    }

    // The password is right from here on, so it is safe to be specific.
    if ($row['access_level'] !== $roleKey) {
        $label = ucfirst($roleKey);
        return 'This account is not ' . article_for($label) . ' ' . $label . ' account. Use the login for your role.';
    }

    if ($roleKey !== 'operator') {
        $profile = load_profile($roleKey, (int) $row['credential_id']);
        if (!$profile || (int) $profile['affiliation_id'] !== $affiliationId) {
            return 'The affiliation you selected does not match this account.';
        }
    }

    if (password_needs_rehash($row['password_hash'], PASSWORD_DEFAULT)) {
        $pdo->prepare('UPDATE user_credentials SET password_hash = ? WHERE credential_id = ?')
            ->execute([password_hash($password, PASSWORD_DEFAULT), $row['credential_id']]);
    }

    // First login of a new account: the password alone is not enough, a code is emailed (verify-code.php).
    if ((int) $row['needs_code'] === 1) {
        $pdo->prepare('UPDATE user_credentials SET failed_attempts = 0, locked_until = NULL WHERE credential_id = ?')
            ->execute([$row['credential_id']]);
        $sent = issue_login_code((int) $row['credential_id'], $row['email']);
        start_session();
        session_regenerate_id(true);
        $_SESSION = [
            'pending_uid' => (int) $row['credential_id'],
            'pending_sv'  => (int) $row['session_version'],
            'pending_at'  => time(),
            'code_status' => $sent,
            'csrf'        => bin2hex(random_bytes(32)),
        ];
        return null;
    }

    complete_login($row);
    return null;
}

/** Signs the account in. $row needs credential_id, access_level and session_version. */
function complete_login(array $row): void
{
    db()->prepare('UPDATE user_credentials SET failed_attempts = 0, locked_until = NULL, last_login_at = NOW() WHERE credential_id = ?')
        ->execute([$row['credential_id']]);

    start_session();
    session_regenerate_id(true);       // new session id after login (prevents session fixation)
    unset($_SESSION['pending_uid'], $_SESSION['pending_sv'], $_SESSION['pending_at'], $_SESSION['code_status']);
    $_SESSION['uid']        = (int) $row['credential_id'];
    $_SESSION['level']      = $row['access_level'];
    $_SESSION['last_seen']  = time();
    $_SESSION['sv']         = (int) $row['session_version'];
    $_SESSION['csrf']       = bin2hex(random_bytes(32));
}

/** The account waiting on its emailed code, or null. It is not signed in yet. */
function pending_login(): ?array
{
    start_session();
    $id = $_SESSION['pending_uid'] ?? null;
    if (!is_int($id) || time() - (int) ($_SESSION['pending_at'] ?? 0) > 900) {
        return null;
    }
    $s = db()->prepare('SELECT credential_id, email, access_level, session_version FROM user_credentials WHERE credential_id = ? AND is_active = 1');
    $s->execute([$id]);
    $row = $s->fetch();
    // A deactivation or password reset in the meantime cancels the waiting login.
    return $row && (int) $row['session_version'] === (int) $_SESSION['pending_sv'] ? $row : null;
}

/** Counts a wrong password (login or "current password" on the change-password page) and locks after too many. */
function record_failed_login(int $credentialId): void
{
    // locked_until is assigned first so it sees the attempt count from before this failure.
    db()->prepare(
        'UPDATE user_credentials
            SET locked_until    = IF(failed_attempts + 1 >= ?, NOW() + INTERVAL ? MINUTE, locked_until),
                failed_attempts = failed_attempts + 1
          WHERE credential_id = ?'
    )->execute([LOGIN_MAX_ATTEMPTS, LOGIN_LOCK_MINUTES, $credentialId]);
}

/* ---------- Small view helper ---------- */

function h(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
