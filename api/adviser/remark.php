<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/testing.php';

// POST {"test_id": 12, "body": "..."}  ->  {"message": "..."}   Advisers leave remarks (comments) on a testing record.
run_api(function () {
    $user = require_role_api('adviser');
    $in = post_input();
    json_out(['message' => add_test_remark((int) ($in['test_id'] ?? 0), $user['id'], (string) ($in['body'] ?? ''))]);
});
