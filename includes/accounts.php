<?php
declare(strict_types=1);

/**
 * Account logic shared by the login pages, the command-line script and (later)
 * the admin screen that reviews access requests.
 *
 * Tables: user_credentials (login details) + one account table per role (name, affiliation).
 * Keys: credential_id is the surrogate key every foreign key uses (the role tables share it as their primary key);
 * account_code is the readable ID people see, e.g. ADM-MR26001, and lives only in the role tables.
 * In PHP: $user['id'] is the credential_id (int), $user['code'] is the account code.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/codes.php';

const ACCESS_LEVELS = ['admin', 'adviser', 'operator', 'donor'];
const ROLE_PREFIX   = ['admin' => 'ADM', 'operator' => 'OPR', 'adviser' => 'ADV', 'donor' => 'DON'];

// Fixed whitelist: these are the only table/column names ever placed into SQL.
// Every role table is keyed by credential_id (the same number as the login it belongs to).
const ROLE_TABLE = [
    'admin'    => ['admin_accounts',    'credential_id'],
    'operator' => ['operator_accounts', 'credential_id'],
    'adviser'  => ['adviser_accounts',  'credential_id'],
    'donor'    => ['donor_accounts',    'credential_id'],
];

/* ---------- Names ---------- */

function normalize_name(string $s): string
{
    return trim((string) preg_replace('/\s+/u', ' ', $s));
}

/** First letter of a name as A-Z (accents stripped when possible, 'X' as a last resort). */
function initial_of(string $name): string
{
    $name = trim($name);
    if ($name === '') {
        return 'X';
    }
    $c = mb_strtoupper(mb_substr($name, 0, 1));
    if (preg_match('/^[A-Z]$/', $c)) {
        return $c;
    }
    if (function_exists('iconv')) {
        $t = @iconv('UTF-8', 'ASCII//TRANSLIT', $c);
        if ($t !== false) {
            $t = (string) preg_replace('/[^A-Z]/', '', strtoupper($t));
            if ($t !== '') {
                return $t[0];
            }
        }
    }
    return 'X';
}

function make_initials(string $first, string $last): string
{
    return initial_of($first) . initial_of($last);
}

function make_full_name(string $first, ?string $middle, string $last, ?string $suffix): string
{
    return implode(' ', array_filter([$first, $middle, $last, $suffix], fn ($p) => $p !== null && $p !== ''));
}

/* ---------- Affiliations ---------- */

/** Dropdown options for a role: [['id' => 1, 'name' => 'Data Team'], ...] */
function affiliation_options(string $level): array
{
    $stmt = db()->prepare(
        'SELECT affiliation_id, affiliation_name FROM affiliation
          WHERE access_level = ? AND is_active = 1
          ORDER BY sort_order, affiliation_name'
    );
    $stmt->execute([$level]);
    return array_map(fn ($r) => ['id' => (int) $r['affiliation_id'], 'name' => $r['affiliation_name']], $stmt->fetchAll());
}

function affiliation_belongs_to(int $affiliationId, string $level): bool
{
    $stmt = db()->prepare('SELECT 1 FROM affiliation WHERE affiliation_id = ? AND access_level = ? AND is_active = 1');
    $stmt->execute([$affiliationId, $level]);
    return (bool) $stmt->fetchColumn();
}

/** The "Individual" donor affiliation (added by migrate_signup_verify.sql). */
function individual_affiliation_id(): int
{
    return (int) db()->query("SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND category = 'individual' AND is_active = 1 LIMIT 1")->fetchColumn();
}

/** What other screens call a donor: the school / restaurant / stall, or an individual's own name. */
function donor_label(array $r): string
{
    return $r['affiliation_name'] === 'Individual' ? $r['first_name'] . ' ' . $r['last_name'] : $r['affiliation_name'];
}

/* ---------- Validation ---------- */

/**
 * Cleans and checks the name + affiliation fields.
 * Returns [cleanedPerson, errorMessage]; errorMessage is null when everything is fine.
 * Input keys: first_name, middle_name, last_name, suffix, affiliation_id, contact_number (individual donors only)
 */
function validate_person(array $in, string $level): array
{
    $namePattern = '/^\p{L}[\p{L}\p{M}\s.\'’-]*$/u';

    $first  = normalize_name((string) ($in['first_name'] ?? ''));
    $middle = normalize_name((string) ($in['middle_name'] ?? ''));
    $last   = normalize_name((string) ($in['last_name'] ?? ''));
    $suffix = trim((string) ($in['suffix'] ?? ''));
    $affId  = (int) ($in['affiliation_id'] ?? 0);

    if ($first === '' || mb_strlen($first) > 60 || !preg_match($namePattern, $first)) {
        return [[], 'Enter your first name.'];
    }
    if ($middle !== '' && (mb_strlen($middle) > 60 || !preg_match($namePattern, $middle))) {
        return [[], 'The middle name has characters that are not allowed.'];
    }
    if ($last === '' || mb_strlen($last) > 60 || !preg_match($namePattern, $last)) {
        return [[], 'Enter your last name.'];
    }
    if ($suffix !== '' && !in_array($suffix, SUFFIX_OPTIONS, true)) {
        return [[], 'Choose a suffix from the list.'];
    }
    if (!affiliation_belongs_to($affId, $level)) {
        return [[], 'Choose your affiliation.'];
    }
    $contact = null;
    if ($level === 'donor' && $affId === individual_affiliation_id()) {
        $contact = normalize_name((string) ($in['contact_number'] ?? ''));
        $digits  = strlen((string) preg_replace('/\D/', '', $contact));
        if (!preg_match('/^\+?[0-9 ()-]{7,20}$/', $contact) || $digits < 7 || $digits > 15) {
            return [[], 'Enter a valid contact number.'];
        }
    }

    return [[
        'first_name'     => $first,
        'middle_name'    => $middle !== '' ? $middle : null,
        'last_name'      => $last,
        'suffix'         => $suffix !== '' ? $suffix : null,
        'affiliation_id' => $affId,
        'contact_number' => $contact,
    ], null];
}

function validate_password(string $password, string $confirm): ?string
{
    if (strlen($password) < PASSWORD_MIN_LENGTH || strlen($password) > PASSWORD_MAX_LENGTH) {
        return 'Password must be ' . PASSWORD_MIN_LENGTH . ' to ' . PASSWORD_MAX_LENGTH . ' characters.';
    }
    if ($password !== $confirm) {
        return 'The passwords do not match.';
    }
    return null;
}

/* ---------- Account codes ---------- */

/**
 * ADM-MR26001 = role prefix + first/last initials + 2-digit year + 3-digit counter.
 * The counter runs per role per year (the 2nd admin of 2026 is ...26002, whatever their initials).
 * Call inside a transaction (see codes.php).
 */
function next_account_code(PDO $pdo, string $level, string $first, string $last): string
{
    $yy = date('y');
    return sprintf('%s-%s%s%03d', ROLE_PREFIX[$level], make_initials($first, $last), $yy, next_sequence($pdo, ROLE_PREFIX[$level], $yy));
}

/** The credential_id of the account with this readable code ('ADM-MR26001'), or null. */
function credential_id_by_code(string $code): ?int
{
    $parts = [];
    foreach (ROLE_TABLE as [$table, $idCol]) {
        $parts[] = "SELECT {$idCol} AS id, account_code FROM {$table}";
    }
    $stmt = db()->prepare('SELECT id FROM (' . implode(' UNION ALL ', $parts) . ') a WHERE account_code = ?');
    $stmt->execute([strtoupper(trim($code))]);
    $id = $stmt->fetchColumn();
    return $id === false ? null : (int) $id;
}

/* ---------- Creating accounts ---------- */

/**
 * Creates the credentials row and the role's account row.
 * Returns ['id' => credential_id, 'code' => account code]. $person comes from validate_person().
 * Throws PDOException (code 23000) if the email is taken.
 */
function create_account(string $level, string $email, string $passwordHash, array $person): array
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }

    try {
        $code = next_account_code($pdo, $level, $person['first_name'], $person['last_name']);

        $pdo->prepare('INSERT INTO user_credentials (email, password_hash, access_level) VALUES (?, ?, ?)')
            ->execute([$email, $passwordHash, $level]);
        $id = (int) $pdo->lastInsertId();

        [$table, $idCol] = ROLE_TABLE[$level];
        $pdo->prepare(
            "INSERT INTO {$table} ({$idCol}, account_code, first_name, middle_name, last_name, suffix, affiliation_id)
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $id,
            $code,
            $person['first_name'],
            $person['middle_name'],
            $person['last_name'],
            $person['suffix'],
            $person['affiliation_id'],
        ]);
        if ($level === 'donor' && !empty($person['contact_number'])) {
            $pdo->prepare('UPDATE donor_accounts SET contact_number = ? WHERE credential_id = ?')->execute([$person['contact_number'], $id]);
        }

        if ($own) {
            $pdo->commit();
        }
        return ['id' => $id, 'code' => $code];
    } catch (Throwable $e) {
        if ($own && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/* ---------- Access requests ---------- */

function pending_access_requests(): array
{
    return db()->query(
        "SELECT r.request_id, f.access_level, r.email, r.first_name, r.middle_name, r.last_name, r.suffix,
                f.affiliation_name, r.created_at
           FROM access_requests r
           JOIN affiliation f ON f.affiliation_id = r.affiliation_id
          WHERE r.status = 'pending'
          ORDER BY r.created_at"
    )->fetchAll();
}

/** Approves a pending request: creates the account and marks the request. Returns the new account code. */
function approve_access_request(int $requestId, ?int $reviewedBy = null): string
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare(
            "SELECT r.*, f.access_level FROM access_requests r JOIN affiliation f ON f.affiliation_id = r.affiliation_id
              WHERE r.request_id = ? AND r.status = 'pending' FOR UPDATE"
        );
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            throw new RuntimeException("No pending request with id {$requestId}.");
        }

        $account = create_account($req['access_level'], $req['email'], $req['password_hash'], [
            'first_name'     => $req['first_name'],
            'middle_name'    => $req['middle_name'],
            'last_name'      => $req['last_name'],
            'suffix'         => $req['suffix'],
            'affiliation_id' => (int) $req['affiliation_id'],
            'contact_number' => $req['contact_number'],
        ]);
        $pdo->prepare('UPDATE user_credentials SET needs_code = 1 WHERE credential_id = ?')->execute([$account['id']]);

        $pdo->prepare(
            "UPDATE access_requests
                SET status = 'approved', password_hash = '', reviewed_at = NOW(), reviewed_by = ?, granted_credential_id = ?
              WHERE request_id = ?"
        )->execute([$reviewedBy, $account['id'], $requestId]);

        log_account_event($account['id'], $reviewedBy, 'request_approved', 'Request #' . $requestId . ' (' . $req['email'] . ')');

        $pdo->commit();
        return $account['code'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof PDOException && $e->getCode() === '23000') {
            throw new RuntimeException('An account with this email already exists. The request was left pending.');
        }
        throw $e;
    }
}

function reject_access_request(int $requestId, ?int $reviewedBy = null): bool
{
    $pdo  = db();
    $info = $pdo->prepare('SELECT email FROM access_requests WHERE request_id = ?');
    $info->execute([$requestId]);
    $email = (string) $info->fetchColumn();

    $stmt = $pdo->prepare(
        "UPDATE access_requests SET status = 'rejected', password_hash = '', reviewed_at = NOW(), reviewed_by = ?
          WHERE request_id = ? AND status = 'pending'"
    );
    $stmt->execute([$reviewedBy, $requestId]);
    $done = $stmt->rowCount() > 0;
    if ($done) {
        log_account_event(null, $reviewedBy, 'request_rejected', 'Request #' . $requestId . ' (' . $email . ')');
    }
    return $done;
}

/* ---------- Reading a profile ---------- */

/** Account code, name and affiliation from the role's account table, or null. */
function load_profile(string $level, int $credentialId): ?array
{
    if (!isset(ROLE_TABLE[$level])) {
        return null;
    }
    [$table, $idCol] = ROLE_TABLE[$level];

    $contact = $level === 'donor' ? 'a.contact_number' : 'NULL AS contact_number';
    $stmt = db()->prepare(
        "SELECT a.account_code, a.first_name, a.middle_name, a.last_name, a.suffix, a.affiliation_id, f.affiliation_name, {$contact}
           FROM {$table} a
           JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE a.{$idCol} = ?"
    );
    $stmt->execute([$credentialId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/* ---------- Audit log, passwords ---------- */

/** Adds a line to the account history (account_events). $actorId = the admin who did it, null = the person themselves. */
function log_account_event(?int $credentialId, ?int $actorId, string $type, ?string $detail = null): void
{
    db()->prepare('INSERT INTO account_events (credential_id, actor_id, event_type, detail) VALUES (?, ?, ?, ?)')
        ->execute([$credentialId, $actorId, $type, $detail !== null ? mb_substr($detail, 0, 255) : null]);
}

/** One-time password handed to a person by an admin, e.g. "k7Xm-4PqR-nB9w". They must change it at first login. */
function generate_temp_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';   // no look-alikes (0/O, 1/l/I)
    $groups = [];
    for ($g = 0; $g < 3; $g++) {
        $chunk = '';
        for ($i = 0; $i < 4; $i++) {
            $chunk .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $groups[] = $chunk;
    }
    return implode('-', $groups);
}

/**
 * Sets a new password. Clears any lockout and signs the account out of every other session
 * (session_version goes up; sessions holding an older number are rejected).
 */
function set_account_password(int $credentialId, string $plain, bool $mustChange, ?int $actorId, string $eventType, ?string $detail = null): void
{
    db()->prepare(
        'UPDATE user_credentials
            SET password_hash = ?, must_change_password = ?, password_changed_at = NOW(),
                failed_attempts = 0, locked_until = NULL, session_version = session_version + 1
          WHERE credential_id = ?'
    )->execute([password_hash($plain, PASSWORD_DEFAULT), $mustChange ? 1 : 0, $credentialId]);

    log_account_event($credentialId, $actorId, $eventType, $detail);
}

function account_session_version(int $credentialId): int
{
    $stmt = db()->prepare('SELECT session_version FROM user_credentials WHERE credential_id = ?');
    $stmt->execute([$credentialId]);
    return (int) $stmt->fetchColumn();
}
