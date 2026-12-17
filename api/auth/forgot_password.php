<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';

/**
 * POST api/auth/forgot_password.php  (JSON: {"email": "..."})
 * Records a reset request for the admin to handle (no email server needed).
 * Always answers "ok" so nobody can use the form to find out which emails have accounts.
 */
run_api(function () {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('Use POST.', 405);
    }
    if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        json_error('Your page expired. Reload it and try again.', 403);
    }
    $in = json_decode((string) file_get_contents('php://input'), true);
    $email = strtolower(trim((string) (is_array($in) ? ($in['email'] ?? '') : '')));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
        json_error('Enter a valid email address.', 422);
    }

    $pdo  = db();
    $stmt = $pdo->prepare('SELECT credential_id FROM user_credentials WHERE email = ? AND is_active = 1');
    $stmt->execute([$email]);
    $accountId = $stmt->fetchColumn();

    if ($accountId) {
        $stmt = $pdo->prepare("SELECT 1 FROM password_reset_requests WHERE credential_id = ? AND status = 'pending'");
        $stmt->execute([$accountId]);
        if (!$stmt->fetchColumn()) {
            $pdo->prepare('INSERT INTO password_reset_requests (credential_id) VALUES (?)')->execute([$accountId]);
        }
    }

    json_out(['ok' => true]);
});
