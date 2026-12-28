<?php
declare(strict_types=1);

/**
 * Logic for admin/user-management.php: access requests, password requests, account overview and management.
 * Every change is written to account_events. Rule violations throw ApiError (shown to the admin as a message).
 */

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/mailer.php';

const UM_ACCOUNT_LIMIT = 300;

/* ---------- Helpers ---------- */

/** "SELECT ... FROM admin_accounts UNION ALL ... operator_accounts ..." with one shape: id, code, names, affiliation_id. */
function um_profiles_sql(): string
{
    $parts = [];
    foreach (ROLE_TABLE as [$table, $idCol]) {
        $parts[] = "SELECT {$idCol} AS id, account_code AS code, first_name, middle_name, last_name, suffix, affiliation_id FROM {$table}";
    }
    return implode(' UNION ALL ', $parts);
}

/** @return array<int, array{name: string, code: string}> credential_id => name and account code */
function um_people(array $ids): array
{
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
    if (!$ids) {
        return [];
    }
    $in   = implode(',', array_fill(0, count($ids), '?'));
    $stmt = db()->prepare('SELECT id, code, first_name, last_name FROM (' . um_profiles_sql() . ") p WHERE id IN ({$in})");
    $stmt->execute($ids);
    $people = [];
    foreach ($stmt->fetchAll() as $r) {
        $people[(int) $r['id']] = ['name' => $r['first_name'] . ' ' . $r['last_name'], 'code' => $r['code']];
    }
    return $people;
}

function um_person(array $r, string $prefix = ''): array
{
    $first  = $r[$prefix . 'first_name'];
    $middle = $r[$prefix . 'middle_name'];
    $last   = $r[$prefix . 'last_name'];
    $suffix = $r[$prefix . 'suffix'];
    return [
        'first_name'  => $first,
        'middle_name' => $middle,
        'last_name'   => $last,
        'suffix'      => $suffix,
        'name'        => $first . ' ' . $last,
        'full_name'   => make_full_name($first, $middle, $last, $suffix),
        'initials'    => make_initials($first, $last),
    ];
}

/** Counts for the badge on the "Manage Users" menu item (0 if the tables are not there yet). */
function um_pending_counts(): array
{
    try {
        $pdo = db();
        return [
            'requests' => (int) $pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending'")->fetchColumn(),
            'resets'   => (int) $pdo->query("SELECT COUNT(*) FROM password_reset_requests WHERE status = 'pending'")->fetchColumn(),
        ];
    } catch (Throwable $e) {
        return ['requests' => 0, 'resets' => 0];
    }
}

/* ---------- State for the page ---------- */

function um_state(int $adminId, string $q, string $role, string $status): array
{
    $pdo   = db();
    $union = um_profiles_sql();

    /* --- summary --- */
    $byRole = [];
    foreach (ACCESS_LEVELS as $level) {
        $byRole[$level] = ['total' => 0, 'active' => 0];
    }
    $total = $active = 0;
    foreach ($pdo->query('SELECT access_level, COUNT(*) AS n, SUM(is_active = 1) AS a FROM user_credentials GROUP BY access_level')->fetchAll() as $r) {
        $byRole[$r['access_level']] = ['total' => (int) $r['n'], 'active' => (int) $r['a']];
        $total  += (int) $r['n'];
        $active += (int) $r['a'];
    }
    $locked = (int) $pdo->query('SELECT COUNT(*) FROM user_credentials WHERE locked_until IS NOT NULL AND locked_until > NOW()')->fetchColumn();
    $counts = um_pending_counts();

    /* --- access requests --- */
    $pending = $pdo->query(
        "SELECT r.request_id, f.access_level, r.email, r.first_name, r.middle_name, r.last_name, r.suffix, r.created_at, f.affiliation_name, r.contact_number
           FROM access_requests r JOIN affiliation f ON f.affiliation_id = r.affiliation_id
          WHERE r.status = 'pending' ORDER BY r.created_at"
    )->fetchAll();

    $recent = $pdo->query(
        "SELECT r.request_id, f.access_level, r.email, r.first_name, r.middle_name, r.last_name, r.suffix, r.status,
                r.reviewed_at, r.reviewed_by, r.granted_credential_id, f.affiliation_name
           FROM access_requests r JOIN affiliation f ON f.affiliation_id = r.affiliation_id
          WHERE r.status <> 'pending' ORDER BY r.reviewed_at DESC, r.request_id DESC LIMIT 10"
    )->fetchAll();

    /* --- password requests --- */
    $resetSelect = "SELECT r.request_id, r.status, r.created_at, r.completed_at, r.handled_by,
                           c.credential_id, p.code AS account_code, c.email, c.access_level, p.first_name, p.middle_name, p.last_name, p.suffix
                      FROM password_reset_requests r
                      JOIN user_credentials c ON c.credential_id = r.credential_id
                      JOIN ({$union}) p ON p.id = c.credential_id";
    $resetsPending = $pdo->query($resetSelect . " WHERE r.status = 'pending' ORDER BY r.created_at")->fetchAll();
    $resetsRecent  = $pdo->query($resetSelect . " WHERE r.status <> 'pending' ORDER BY r.completed_at DESC, r.request_id DESC LIMIT 10")->fetchAll();

    /* --- accounts (filtered) --- */
    $where  = [];
    $params = [];
    $q = trim($q);
    if ($q !== '') {
        $like     = '%' . addcslashes($q, '%_\\') . '%';
        $where[]  = "(c.email LIKE ? OR p.code LIKE ? OR CONCAT_WS(' ', p.first_name, p.middle_name, p.last_name) LIKE ?)";
        array_push($params, $like, $like, $like);
    }
    if (in_array($role, ACCESS_LEVELS, true)) {
        $where[]  = 'c.access_level = ?';
        $params[] = $role;
    }
    $statusSql = [
        'active'      => 'c.is_active = 1',
        'inactive'    => 'c.is_active = 0',
        'locked'      => 'c.locked_until IS NOT NULL AND c.locked_until > NOW()',
        'must_change' => 'c.must_change_password = 1',
    ];
    if (isset($statusSql[$status])) {
        $where[] = $statusSql[$status];
    }
    $whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';
    $from = " FROM user_credentials c JOIN ({$union}) p ON p.id = c.credential_id JOIN affiliation f ON f.affiliation_id = p.affiliation_id LEFT JOIN donor_accounts d ON d.credential_id = c.credential_id" . $whereSql;

    $stmt = $pdo->prepare(
        'SELECT c.credential_id, p.code AS account_code, c.email, c.access_level, c.is_active, c.must_change_password, c.last_login_at, c.created_at, c.failed_attempts, c.needs_code,
                (c.locked_until IS NOT NULL AND c.locked_until > NOW()) AS is_locked,
                p.first_name, p.middle_name, p.last_name, p.suffix, p.affiliation_id, f.affiliation_name, d.contact_number'
        . $from . ' ORDER BY c.created_at DESC, c.credential_id LIMIT ' . UM_ACCOUNT_LIMIT
    );
    $stmt->execute($params);
    $accountRows = $stmt->fetchAll();

    $stmt = $pdo->prepare('SELECT COUNT(*)' . $from);
    $stmt->execute($params);
    $matched = (int) $stmt->fetchColumn();

    /* --- activity --- */
    $events = $pdo->query('SELECT event_id, credential_id, actor_id, event_type, detail, created_at FROM account_events ORDER BY event_id DESC LIMIT 40')->fetchAll();

    /* --- names and codes for the people shown in history lists --- */
    $ids = [];
    foreach ($recent as $r)        { $ids[] = $r['reviewed_by']; $ids[] = $r['granted_credential_id']; }
    foreach ($resetsRecent as $r)  { $ids[] = $r['handled_by']; }
    foreach ($events as $e)        { $ids[] = $e['credential_id']; $ids[] = $e['actor_id']; }
    $people = um_people($ids);
    $nameOf = fn ($id) => $id ? ($people[(int) $id]['name'] ?? null) : null;
    $codeOf = fn ($id) => $id ? ($people[(int) $id]['code'] ?? null) : null;

    /* --- dropdown options --- */
    $affiliations = [];
    foreach (ACCESS_LEVELS as $level) {
        $affiliations[$level] = affiliation_options($level);
    }

    $donorGroups = [];
    foreach ($pdo->query("SELECT affiliation_id, category FROM affiliation WHERE access_level = 'donor'")->fetchAll() as $r) {
        $donorGroups[(int) $r['affiliation_id']] = $r['category'];
    }
    foreach ($affiliations['donor'] as &$a) {
        $a['category'] = $donorGroups[$a['id']] ?? null;
    }
    unset($a);

    return [
        'me'      => $adminId,
        'summary' => [
            'total' => $total, 'active' => $active, 'inactive' => $total - $active, 'locked' => $locked,
            'pending_requests' => $counts['requests'], 'pending_resets' => $counts['resets'], 'by_role' => $byRole,
        ],
        'requests' => [
            'pending' => array_map(fn ($r) => ['id' => (int) $r['request_id'], 'level' => $r['access_level'], 'email' => $r['email'],
                'affiliation' => $r['affiliation_name'], 'contact' => $r['contact_number'], 'created_at' => $r['created_at']] + um_person($r), $pending),
            'recent'  => array_map(fn ($r) => ['id' => (int) $r['request_id'], 'level' => $r['access_level'], 'email' => $r['email'],
                'affiliation' => $r['affiliation_name'], 'status' => $r['status'], 'reviewed_at' => $r['reviewed_at'],
                'reviewed_by' => $nameOf($r['reviewed_by']), 'account_code' => $codeOf($r['granted_credential_id'])] + um_person($r), $recent),
        ],
        'resets' => [
            'pending' => array_map(fn ($r) => ['id' => (int) $r['request_id'], 'account_id' => (int) $r['credential_id'], 'code' => $r['account_code'], 'level' => $r['access_level'],
                'email' => $r['email'], 'created_at' => $r['created_at']] + um_person($r), $resetsPending),
            'recent'  => array_map(fn ($r) => ['id' => (int) $r['request_id'], 'account_id' => (int) $r['credential_id'], 'code' => $r['account_code'], 'level' => $r['access_level'],
                'email' => $r['email'], 'status' => $r['status'], 'completed_at' => $r['completed_at'],
                'handled_by' => $nameOf($r['handled_by'])] + um_person($r), $resetsRecent),
        ],
        'accounts' => [
            'matched' => $matched,
            'limit'   => UM_ACCOUNT_LIMIT,
            'rows'    => array_map(fn ($r) => [
                'id' => (int) $r['credential_id'], 'code' => $r['account_code'], 'email' => $r['email'], 'level' => $r['access_level'],
                'active' => (int) $r['is_active'] === 1, 'locked' => (int) $r['is_locked'] === 1,
                'must_change' => (int) $r['must_change_password'] === 1,
                'unverified' => (int) $r['needs_code'] === 1, 'contact' => $r['contact_number'],
                'affiliation' => $r['affiliation_name'], 'affiliation_id' => (int) $r['affiliation_id'],
                'last_login_at' => $r['last_login_at'], 'created_at' => $r['created_at'],
            ] + um_person($r), $accountRows),
        ],
        'activity' => array_map(fn ($e) => [
            'id' => (int) $e['event_id'], 'type' => $e['event_type'], 'detail' => $e['detail'], 'created_at' => $e['created_at'],
            'account_code' => $codeOf($e['credential_id']), 'account_name' => $nameOf($e['credential_id']),
            'actor_code' => $codeOf($e['actor_id']), 'actor_name' => $nameOf($e['actor_id']),
        ], $events),
        'affiliations' => $affiliations,
        'suffixes'     => SUFFIX_OPTIONS,
    ];
}

/* ---------- Access requests ---------- */

function um_mail_note(string $result): string
{
    return ['sent' => 'An email was sent to them.', 'logged' => 'Email is not set up: the message is in storage/mail-outbox.php.'][$result]
        ?? 'The email could not be sent, so tell them yourself.';
}

function um_approve_request(int $adminId, int $requestId): string
{
    try {
        $code = approve_access_request($requestId, $adminId);
    } catch (RuntimeException $e) {
        throw new ApiError($e->getMessage(), 409);
    }
    $s = db()->prepare('SELECT email, first_name FROM access_requests WHERE request_id = ?');
    $s->execute([$requestId]);
    $r = $s->fetch();
    $mail = send_account_ready_email($r['email'], $r['first_name'], true);
    return "Approved. The new account is {$code}. " . um_mail_note($mail);
}

function um_reject_request(int $adminId, int $requestId): string
{
    if (!reject_access_request($requestId, $adminId)) {
        throw new ApiError('That request has already been handled.', 409);
    }
    return 'Request rejected.';
}

/* ---------- Passwords ---------- */

/** Gives the account a temporary password and closes its pending requests. Returns the password (shown once). */
function um_reset_password(int $adminId, int $accountId): array
{
    if ($accountId === $adminId) {
        throw new ApiError('Use Change password for your own account.', 422);
    }
    $temp = generate_temp_password();

    $person = in_transaction(function (PDO $pdo) use ($adminId, $accountId, $temp) {
        $stmt = $pdo->prepare('SELECT credential_id FROM user_credentials WHERE credential_id = ? FOR UPDATE');
        $stmt->execute([$accountId]);
        if (!$stmt->fetchColumn()) {
            throw new ApiError('Account not found.', 404);
        }
        set_account_password($accountId, $temp, true, $adminId, 'password_reset', 'Temporary password issued');
        $pdo->prepare("UPDATE password_reset_requests SET status = 'done', completed_at = NOW(), handled_by = ? WHERE credential_id = ? AND status = 'pending'")
            ->execute([$adminId, $accountId]);
        return um_people([$accountId])[$accountId] ?? ['name' => 'Account', 'code' => ''];
    });

    return ['account_id' => $accountId, 'code' => $person['code'], 'name' => $person['name'], 'temp_password' => $temp];
}

function um_dismiss_reset(int $adminId, int $requestId): string
{
    $stmt = db()->prepare("UPDATE password_reset_requests SET status = 'dismissed', completed_at = NOW(), handled_by = ? WHERE request_id = ? AND status = 'pending'");
    $stmt->execute([$adminId, $requestId]);
    if ($stmt->rowCount() === 0) {
        throw new ApiError('That request has already been handled.', 409);
    }
    $acc = db()->prepare('SELECT credential_id FROM password_reset_requests WHERE request_id = ?');
    $acc->execute([$requestId]);
    $who = $acc->fetchColumn();
    log_account_event($who === false ? null : (int) $who, $adminId, 'reset_dismissed');
    return 'Password request dismissed.';
}

/* ---------- Accounts ---------- */

function um_load_credentials(int $accountId): array
{
    $stmt = db()->prepare('SELECT credential_id, email, access_level, is_active FROM user_credentials WHERE credential_id = ?');
    $stmt->execute([$accountId]);
    $row = $stmt->fetch();
    if (!$row) {
        throw new ApiError('Account not found.', 404);
    }
    return $row;
}

function um_set_active(int $adminId, int $accountId, bool $active): string
{
    $acc = um_load_credentials($accountId);
    if (!$active) {
        if ($accountId === $adminId) {
            throw new ApiError('You cannot deactivate your own account.', 422);
        }
        if ($acc['access_level'] === 'admin') {
            $left = (int) db()->query("SELECT COUNT(*) FROM user_credentials WHERE access_level = 'admin' AND is_active = 1")->fetchColumn();
            if ($left <= 1) {
                throw new ApiError('At least one active admin account is required.', 422);
            }
        }
    }
    db()->prepare('UPDATE user_credentials SET is_active = ? WHERE credential_id = ?')->execute([$active ? 1 : 0, $accountId]);
    log_account_event($accountId, $adminId, $active ? 'reactivated' : 'deactivated');
    return $active ? 'Account reactivated.' : 'Account deactivated. They are signed out.';
}

function um_unlock(int $adminId, int $accountId): string
{
    um_load_credentials($accountId);
    db()->prepare('UPDATE user_credentials SET failed_attempts = 0, locked_until = NULL WHERE credential_id = ?')->execute([$accountId]);
    log_account_event($accountId, $adminId, 'unlocked');
    return 'Account unlocked.';
}

/** Operators have one automatic affiliation; everyone else picks one. */
function um_resolve_affiliation(string $level, array $in): array
{
    if ($level === 'operator') {
        $options = affiliation_options('operator');
        $in['affiliation_id'] = $options[0]['id'] ?? 0;
    }
    return $in;
}

function um_clean_email(array $in): string
{
    $email = strtolower(trim((string) ($in['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        throw new ApiError('Enter a valid email address.', 422);
    }
    return $email;
}

/** Edits name, suffix, affiliation and email. The account ID and role never change. */
function um_update_account(int $adminId, int $accountId, array $in): string
{
    $acc   = um_load_credentials($accountId);
    $level = $acc['access_level'];

    $in = um_resolve_affiliation($level, $in);
    [$person, $err] = validate_person($in, $level);
    if ($err !== null) {
        throw new ApiError($err, 422);
    }
    $email = um_clean_email($in);
    $before = load_profile($level, $accountId);

    try {
        in_transaction(function (PDO $pdo) use ($level, $accountId, $person, $email) {
            [$table, $idCol] = ROLE_TABLE[$level];
            $pdo->prepare("UPDATE {$table} SET first_name = ?, middle_name = ?, last_name = ?, suffix = ?, affiliation_id = ? WHERE {$idCol} = ?")
                ->execute([$person['first_name'], $person['middle_name'], $person['last_name'], $person['suffix'], $person['affiliation_id'], $accountId]);
            if ($level === 'donor') {
                $pdo->prepare('UPDATE donor_accounts SET contact_number = ? WHERE credential_id = ?')->execute([$person['contact_number'], $accountId]);
            }
            $pdo->prepare('UPDATE user_credentials SET email = ? WHERE credential_id = ?')->execute([$email, $accountId]);
        });
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            throw new ApiError('Another account already uses that email.', 409);
        }
        throw $e;
    }

    $changed = [];
    if ($before) {
        if ($before['first_name'] !== $person['first_name'] || $before['middle_name'] !== $person['middle_name']
            || $before['last_name'] !== $person['last_name'] || $before['suffix'] !== $person['suffix']) { $changed[] = 'name'; }
        if ((int) $before['affiliation_id'] !== $person['affiliation_id']) { $changed[] = 'affiliation'; }
        if ($before['contact_number'] !== $person['contact_number']) { $changed[] = 'contact number'; }
    }
    if ($email !== $acc['email']) { $changed[] = 'email'; }

    if (!$changed) {
        return 'Nothing changed.';
    }
    log_account_event($accountId, $adminId, 'profile_updated', 'Changed ' . implode(', ', $changed));
    return 'Account updated.';
}

/** Creates an account with a temporary password the person must change at first login. */
function um_create_account(int $adminId, array $in): array
{
    $level = (string) ($in['level'] ?? '');
    if (!in_array($level, ACCESS_LEVELS, true)) {
        throw new ApiError('Choose a role.', 422);
    }
    $in    = um_resolve_affiliation($level, $in);
    $email = um_clean_email($in);
    $temp  = generate_temp_password();
    $person = [];

    try {
        // One transaction: a new school / restaurant / stall is only kept if the account is created too.
        $account = in_transaction(function (PDO $pdo) use ($level, $email, $temp, $in, &$person, $adminId) {
            if ($level === 'donor' && ($in['affiliation_id'] ?? '') === 'new') {
                $in['affiliation_id'] = um_add_affiliation($in);
            }
            [$person, $err] = validate_person($in, $level);
            if ($err !== null) {
                throw new ApiError($err, 422);
            }
            $account = create_account($level, $email, password_hash($temp, PASSWORD_DEFAULT), $person);
            $pdo->prepare('UPDATE user_credentials SET must_change_password = 1, needs_code = 1 WHERE credential_id = ?')->execute([$account['id']]);
            log_account_event($account['id'], $adminId, 'account_created', ucfirst($level) . ' account added by an admin');
            return $account;
        });
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            throw new ApiError('An account with that email already exists.', 409);
        }
        throw $e;
    }

    $mail = send_account_ready_email($email, $person['first_name'], false);

    return ['mail_note' => um_mail_note($mail), 'account_id' => $account['id'], 'code' => $account['code'], 'name' => $person['first_name'] . ' ' . $person['last_name'], 'temp_password' => $temp];
}

/** A new school, restaurant or stall typed by the admin while adding a donor. Returns its affiliation id. */
function um_add_affiliation(array $in): int
{
    $name     = normalize_name((string) ($in['new_affiliation'] ?? ''));
    $category = (string) ($in['new_category'] ?? '');
    if (mb_strlen($name) < 2 || mb_strlen($name) > 60) {
        throw new ApiError('Enter the name of the school, restaurant or stall (2 to 60 characters).', 422);
    }
    if (!in_array($category, ['school', 'restaurant', 'stall'], true)) {
        throw new ApiError('Choose whether it is a school, restaurant or stall.', 422);
    }
    $pdo = db();
    $s = $pdo->prepare("SELECT affiliation_id FROM affiliation WHERE access_level = 'donor' AND affiliation_name = ?");
    $s->execute([$name]);
    if ($s->fetchColumn()) {
        throw new ApiError('That name is already in the list. Choose it from the dropdown.', 409);
    }
    $pdo->prepare("INSERT INTO affiliation (access_level, affiliation_name, sort_order, category) VALUES ('donor', ?, 100, ?)")->execute([$name, $category]);
    return (int) $pdo->lastInsertId();
}
