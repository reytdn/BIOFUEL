<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/operator.php';
require_once __DIR__ . '/../../includes/testing_history.php';

// POST: {"action": "test_save", ...fields} records a result; {"test_id": 12, "body": "..."} adds a remark. Admins only.
run_api(function () {
    $admin = require_admin_api();
    $in    = post_input();
    $action = $in['action'] ?? '';
    if ($action === 'history') {
        json_out(['history' => test_history((int) ($in['test_id'] ?? 0))]);
        return;
    }
    $message = match ($action) {
        'test_save'   => save_test_record($admin['id'], $in),
        'test_update' => change_test_record($admin['id'], $in, false),
        'test_delete' => change_test_record($admin['id'], $in, true),
        default       => add_test_remark((int) ($in['test_id'] ?? 0), $admin['id'], (string) ($in['body'] ?? '')),
    };
    json_out(['message' => $message]);
});
