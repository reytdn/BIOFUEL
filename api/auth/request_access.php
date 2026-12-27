<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

/**
 * POST api/auth/request_access.php  (JSON) - a donor, operator or adviser asks for an account.
 * Needs "role" in the body. Admin accounts are never self-requested.
 * Stores the details (password hashed) in access_requests with status 'pending'.
 * Always answers "ok" for valid input, so the form can't be used to find out which emails already exist.
 */
run_api(function () {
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

    $level = (string) ($in['role'] ?? '');
    if (!in_array($level, ['donor', 'adviser', 'operator'], true)) {
        json_error('Access cannot be requested for this role.', 422);
    }
    if ($level === 'operator') {
        // Operators have one automatic affiliation, so the form doesn't ask for it.
        $in['affiliation_id'] = affiliation_options('operator')[0]['id'] ?? 0;
    }

    if ($level === 'donor') {
        // Only individuals sign themselves up; schools, restaurants and stalls are added by an admin.
        $in['affiliation_id'] = individual_affiliation_id();
    }

    $email = strtolower(trim((string) ($in['email'] ?? '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        json_error('Enter a valid email address.', 422);
    }

    $passwordError = validate_password((string) ($in['password'] ?? ''), (string) ($in['confirm_password'] ?? ''));
    if ($passwordError !== null) {
        json_error($passwordError, 422);
    }

    [$person, $personError] = validate_person($in, $level);
    if ($personError !== null) {
        json_error($personError, 422);
    }

    $pdo = db();

    $stmt = $pdo->prepare('SELECT 1 FROM user_credentials WHERE email = ?');
    $stmt->execute([$email]);
    $hasAccount = (bool) $stmt->fetchColumn();

    $stmt = $pdo->prepare("SELECT 1 FROM access_requests WHERE email = ? AND status = 'pending'");
    $stmt->execute([$email]);
    $hasPending = (bool) $stmt->fetchColumn();

    if (!$hasAccount && !$hasPending) {
        $pdo->prepare(
            'INSERT INTO access_requests
                    (email, password_hash, first_name, middle_name, last_name, suffix, affiliation_id, contact_number)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $email,
            password_hash((string) $in['password'], PASSWORD_DEFAULT),
            $person['first_name'],
            $person['middle_name'],
            $person['last_name'],
            $person['suffix'],
            $person['affiliation_id'],
            $person['contact_number'],
        ]);
    }

    json_out(['ok' => true]);
});
