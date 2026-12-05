<?php
declare(strict_types=1);

/**
 * Account logic shared by the login pages, the command-line script and (later)
 * the admin screen that reviews access requests.
 *
 * Tables: user_credentials (login details) + one account table per role
 * (name, affiliation). account_id is the formatted ID, e.g. ADM-MR26001.
 */

require_once __DIR__ . '/db.php';

const ACCESS_LEVELS = ['admin', 'adviser', 'operator', 'donor'];
const ROLE_PREFIX   = ['admin' => 'ADM', 'operator' => 'OPR', 'adviser' => 'ADV', 'donor' => 'DON'];

// Fixed whitelist: these are the only table/column names ever placed into SQL.
const ROLE_TABLE = [
    'admin'    => ['admin_accounts',    'admin_id'],
    'operator' => ['operator_accounts', 'operator_id'],
    'adviser'  => ['adviser_accounts',  'adviser_id'],
    'donor'    => ['donor_accounts',    'donor_id'],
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

/* ---------- Validation ---------- */

/**
 * Cleans and checks the name + affiliation fields.
 * Returns [cleanedPerson, errorMessage]; errorMessage is null when everything is fine.
 * Input keys: first_name, middle_name, last_name, suffix, affiliation_id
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

    return [[
        'first_name'     => $first,
        'middle_name'    => $middle !== '' ? $middle : null,
        'last_name'      => $last,
        'suffix'         => $suffix !== '' ? $suffix : null,
        'affiliation_id' => $affId,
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

/* ---------- Account IDs ---------- */

/**
 * ADM-MR26001 = role prefix + first/last initials + 2-digit year + 3-digit counter.
 * The counter runs per role per year (the 2nd admin of 2026 is ...26002, whatever their initials).
 * Call inside a transaction: the counter row stays locked until commit, so two people
 * signing up at once can never get the same number.
 */
function next_account_id(PDO $pdo, string $level, string $first, string $last): string
{
    $yy = date('y');

    $pdo->prepare(
        'INSERT INTO account_counters (access_level, year_code, last_number) VALUES (?, ?, 1)
         ON DUPLICATE KEY UPDATE last_number = last_number + 1'
    )->execute([$level, $yy]);

    $stmt = $pdo->prepare('SELECT last_number FROM account_counters WHERE access_level = ? AND year_code = ?');
    $stmt->execute([$level, $yy]);
    $n = (int) $stmt->fetchColumn();

    return sprintf('%s-%s%s%03d', ROLE_PREFIX[$level], make_initials($first, $last), $yy, $n);
}

/* ---------- Creating accounts ---------- */

/**
 * Creates the credentials row and the role's account row. Returns the new account ID.
 * $person comes from validate_person(). Throws PDOException (code 23000) if the email is taken.
 */
function create_account(string $level, string $email, string $passwordHash, array $person): string
{
    $pdo = db();
    $own = !$pdo->inTransaction();
    if ($own) {
        $pdo->beginTransaction();
    }

    try {
        $id = next_account_id($pdo, $level, $person['first_name'], $person['last_name']);

        $pdo->prepare('INSERT INTO user_credentials (account_id, email, password_hash, access_level) VALUES (?, ?, ?, ?)')
            ->execute([$id, $email, $passwordHash, $level]);

        [$table, $idCol] = ROLE_TABLE[$level];
        $pdo->prepare(
            "INSERT INTO {$table} ({$idCol}, first_name, middle_name, last_name, suffix, affiliation_id)
             VALUES (?, ?, ?, ?, ?, ?)"
        )->execute([
            $id,
            $person['first_name'],
            $person['middle_name'],
            $person['last_name'],
            $person['suffix'],
            $person['affiliation_id'],
        ]);

        if ($own) {
            $pdo->commit();
        }
        return $id;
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
        "SELECT r.request_id, r.access_level, r.email, r.first_name, r.middle_name, r.last_name, r.suffix,
                f.affiliation_name, r.created_at
           FROM access_requests r
           JOIN affiliation f ON f.affiliation_id = r.affiliation_id
          WHERE r.status = 'pending'
          ORDER BY r.created_at"
    )->fetchAll();
}

/** Approves a pending request: creates the account and marks the request. Returns the new account ID. */
function approve_access_request(int $requestId, ?string $reviewedBy = null): string
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare("SELECT * FROM access_requests WHERE request_id = ? AND status = 'pending' FOR UPDATE");
        $stmt->execute([$requestId]);
        $req = $stmt->fetch();
        if (!$req) {
            throw new RuntimeException("No pending request with id {$requestId}.");
        }

        $id = create_account($req['access_level'], $req['email'], $req['password_hash'], [
            'first_name'     => $req['first_name'],
            'middle_name'    => $req['middle_name'],
            'last_name'      => $req['last_name'],
            'suffix'         => $req['suffix'],
            'affiliation_id' => (int) $req['affiliation_id'],
        ]);

        $pdo->prepare(
            "UPDATE access_requests
                SET status = 'approved', reviewed_at = NOW(), reviewed_by = ?, granted_account_id = ?
              WHERE request_id = ?"
        )->execute([$reviewedBy, $id, $requestId]);

        $pdo->commit();
        return $id;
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

function reject_access_request(int $requestId, ?string $reviewedBy = null): bool
{
    $stmt = db()->prepare(
        "UPDATE access_requests SET status = 'rejected', reviewed_at = NOW(), reviewed_by = ?
          WHERE request_id = ? AND status = 'pending'"
    );
    $stmt->execute([$reviewedBy, $requestId]);
    return $stmt->rowCount() > 0;
}

/* ---------- Reading a profile ---------- */

/** Name + affiliation from the role's account table, or null. */
function load_profile(string $level, string $accountId): ?array
{
    if (!isset(ROLE_TABLE[$level])) {
        return null;
    }
    [$table, $idCol] = ROLE_TABLE[$level];

    $stmt = db()->prepare(
        "SELECT a.first_name, a.middle_name, a.last_name, a.suffix, a.affiliation_id, f.affiliation_name
           FROM {$table} a
           JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE a.{$idCol} = ?"
    );
    $stmt->execute([$accountId]);
    $row = $stmt->fetch();
    return $row ?: null;
}
