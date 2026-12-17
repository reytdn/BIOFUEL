<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/user_admin.php';

// POST {"action": "...", ...}  ->  {"message": "..."}   (reset_password and create_account also return a one-time password)
run_api(function () {
    $admin   = require_admin_api();
    $in      = post_input();
    $adminId = $admin['id'];
    $account = (int) ($in['account_id'] ?? 0);
    $request = (int) ($in['request_id'] ?? 0);

    switch ($in['action'] ?? '') {
        case 'approve_request':
            json_out(['message' => um_approve_request($adminId, $request)]);
        case 'reject_request':
            json_out(['message' => um_reject_request($adminId, $request)]);
        case 'reset_password':
            json_out(['message' => 'Temporary password created.'] + um_reset_password($adminId, $account));
        case 'dismiss_reset':
            json_out(['message' => um_dismiss_reset($adminId, $request)]);
        case 'set_active':
            json_out(['message' => um_set_active($adminId, $account, !empty($in['active']))]);
        case 'unlock':
            json_out(['message' => um_unlock($adminId, $account)]);
        case 'update_account':
            json_out(['message' => um_update_account($adminId, $account, $in)]);
        case 'create_account':
            json_out(['message' => 'Account created.'] + um_create_account($adminId, $in));
        default:
            json_error('Unknown action.', 422);
    }
});
