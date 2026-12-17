<?php
/**
 * Command-line tool for accounts and access requests.
 *
 *   php scripts/accounts.php add --level=admin --email=you@example.com --first=Maria --last=Reyes --affiliation="Data Team" [--middle=Lopez] [--suffix=Jr.] [--password=...]
 *   php scripts/accounts.php demo [--password=...]          test accounts for operator, adviser and donor (admin comes from database/seed_admin.sql)
 *   php scripts/accounts.php list                           all accounts
 *   php scripts/accounts.php reset --email=you@example.com [--password=...]
 *   php scripts/accounts.php requests                       pending access requests
 *   php scripts/accounts.php approve <request_id> [--by=ADM-MR26001]
 *   php scripts/accounts.php reject <request_id> [--by=ADM-MR26001]
 *
 * If you leave --password out you will be asked for it, so it never lands in your terminal history.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/accounts.php';

function fail(string $msg): void
{
    fwrite(STDERR, "Error: {$msg}\n");
    exit(1);
}

function ask_password(): string
{
    echo 'Password (' . PASSWORD_MIN_LENGTH . '-' . PASSWORD_MAX_LENGTH . ' characters): ';
    $unix = DIRECTORY_SEPARATOR === '/';
    if ($unix) { shell_exec('stty -echo'); }
    $pw = rtrim((string) fgets(STDIN), "\r\n");
    if ($unix) { shell_exec('stty echo'); echo "\n"; }
    return $pw;
}

function check_password(string $pw): void
{
    if (strlen($pw) < PASSWORD_MIN_LENGTH || strlen($pw) > PASSWORD_MAX_LENGTH) {
        fail('Password must be ' . PASSWORD_MIN_LENGTH . ' to ' . PASSWORD_MAX_LENGTH . ' characters.');
    }
}

/** Splits arguments into positional values and --key=value options. */
function parse_args(array $argv): array
{
    $pos = [];
    $opt = [];
    foreach (array_slice($argv, 2) as $a) {
        if (preg_match('/^--([a-z-]+)=(.*)$/s', $a, $m)) {
            $opt[$m[1]] = $m[2];
        } else {
            $pos[] = $a;
        }
    }
    return [$pos, $opt];
}

function affiliation_id_by_name(string $level, string $name): int
{
    foreach (affiliation_options($level) as $a) {
        if (strcasecmp($a['name'], $name) === 0) {
            return $a['id'];
        }
    }
    $names = implode(', ', array_column(affiliation_options($level), 'name'));
    fail("Unknown affiliation \"{$name}\" for {$level}. Choose one of: {$names}");
    return 0;
}

/** Looks up --by=ADM-MR26001 (the readable code) and returns that admin's credential_id. */
function by_option(array $opt): ?int
{
    if (($opt['by'] ?? '') === '') {
        return null;
    }
    $id = credential_id_by_code($opt['by']);
    if ($id === null) {
        fail("No account with code {$opt['by']} (use the readable code, e.g. ADM-MR26001).");
    }
    return $id;
}

/** Returns ['id' => credential_id, 'code' => account code]. */
function add_account(string $level, string $email, string $affiliation, array $nameParts, string $password): array
{
    [$person, $err] = validate_person([
        'first_name'     => $nameParts['first'],
        'middle_name'    => $nameParts['middle'] ?? '',
        'last_name'      => $nameParts['last'],
        'suffix'         => $nameParts['suffix'] ?? '',
        'affiliation_id' => affiliation_id_by_name($level, $affiliation),
    ], $level);
    if ($err !== null) {
        fail($err);
    }
    return create_account($level, $email, password_hash($password, PASSWORD_DEFAULT), $person);
}

$cmd = $argv[1] ?? '';
[$pos, $opt] = parse_args($argv);

try {
    $pdo = db();

    switch ($cmd) {
        case 'add':
            $level = strtolower($opt['level'] ?? '');
            $email = strtolower(trim($opt['email'] ?? ''));
            if (!in_array($level, ACCESS_LEVELS, true)) { fail('--level must be one of: ' . implode(', ', ACCESS_LEVELS)); }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fail('--email is missing or not a valid email.'); }
            if (($opt['first'] ?? '') === '' || ($opt['last'] ?? '') === '') { fail('--first and --last are required.'); }
            $affiliation = $level === 'operator' ? 'Operator' : ($opt['affiliation'] ?? '');
            if ($affiliation === '') { fail('--affiliation is required for ' . $level . '.'); }
            $password = $opt['password'] ?? ask_password();
            check_password($password);

            $account = add_account($level, $email, $affiliation, [
                'first' => $opt['first'], 'middle' => $opt['middle'] ?? '', 'last' => $opt['last'], 'suffix' => $opt['suffix'] ?? '',
            ], $password);
            echo "Created {$level} account {$account['code']} ({$email})\n";
            break;

        case 'demo':
            $password = $opt['password'] ?? ask_password();
            check_password($password);
            $demo = [
                ['operator', 'operator@bioloop.test', 'Operator',       'Oliver', 'Perez'],
                ['adviser',  'adviser@bioloop.test',  'School Adviser', 'Marco',  'Cruz'],
                ['donor',    'donor@bioloop.test',    'Restaurant A',   'Juan',   'Cruz'],
            ];
            foreach ($demo as [$level, $email, $aff, $first, $last]) {
                $stmt = $pdo->prepare('SELECT credential_id FROM user_credentials WHERE email = ?');
                $stmt->execute([$email]);
                if ($stmt->fetchColumn()) {
                    echo "Skipped {$email} (already exists)\n";
                    continue;
                }
                $account = add_account($level, $email, $aff, ['first' => $first, 'last' => $last], $password);
                echo "Created {$account['code']}  {$email}\n";
            }
            break;

        case 'list':
            $parts = [];
            foreach (ROLE_TABLE as [$table, $idCol]) {
                $parts[] = "SELECT {$idCol} AS id, account_code FROM {$table}";
            }
            $rows = $pdo->query(
                'SELECT p.account_code, c.access_level, c.email, c.is_active, c.last_login_at
                   FROM user_credentials c JOIN (' . implode(' UNION ALL ', $parts) . ') p ON p.id = c.credential_id
                  ORDER BY p.account_code'
            )->fetchAll();
            if (!$rows) { echo "No accounts yet.\n"; }
            foreach ($rows as $r) {
                printf("%-12s %-9s %-32s %s  last login: %s\n", $r['account_code'], $r['access_level'], $r['email'],
                    $r['is_active'] ? 'active  ' : 'INACTIVE', $r['last_login_at'] ?? 'never');
            }
            break;

        case 'reset':
            $email = strtolower(trim($opt['email'] ?? ''));
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fail('--email is missing or not a valid email.'); }
            $password = $opt['password'] ?? ask_password();
            check_password($password);

            $stmt = $pdo->prepare('SELECT credential_id FROM user_credentials WHERE email = ?');
            $stmt->execute([$email]);
            $credentialId = $stmt->fetchColumn();
            if (!$credentialId) { fail("No account with email {$email}."); }

            $pdo->prepare('UPDATE user_credentials SET password_hash = ?, failed_attempts = 0, locked_until = NULL, password_changed_at = NOW(), session_version = session_version + 1 WHERE credential_id = ?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $credentialId]);
            $pdo->prepare("UPDATE password_reset_requests SET status = 'done', completed_at = NOW() WHERE credential_id = ? AND status = 'pending'")
                ->execute([$credentialId]);
            echo "Password updated for {$email}\n";
            break;

        case 'requests':
            $rows = pending_access_requests();
            if (!$rows) { echo "No pending access requests.\n"; }
            foreach ($rows as $r) {
                $name = make_full_name($r['first_name'], $r['middle_name'], $r['last_name'], $r['suffix']);
                printf("#%-4d %-8s %-28s %-32s %-14s %s\n", $r['request_id'], $r['access_level'], $name, $r['email'], $r['affiliation_name'], $r['created_at']);
            }
            break;

        case 'approve':
            $requestId = (int) ($pos[0] ?? 0);
            if ($requestId < 1) { fail('Usage: approve <request_id> [--by=ADM-XX26001]'); }
            $code = approve_access_request($requestId, by_option($opt));
            echo "Request #{$requestId} approved. New account: {$code}\n";
            break;

        case 'reject':
            $requestId = (int) ($pos[0] ?? 0);
            if ($requestId < 1) { fail('Usage: reject <request_id> [--by=ADM-XX26001]'); }
            echo reject_access_request($requestId, by_option($opt))
                ? "Request #{$requestId} rejected.\n"
                : "No pending request with id {$requestId}.\n";
            break;

        default:
            fail("Unknown command. Try: add | demo | list | reset | requests | approve | reject (see the comment at the top of this file).");
    }
} catch (RuntimeException $e) {
    fail($e->getMessage());
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        fail('That email already has an account.');
    }
    fail('Database error: ' . $e->getMessage());
}
