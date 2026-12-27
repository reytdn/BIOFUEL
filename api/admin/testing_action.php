<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/testing_admin.php';

// POST {"action": ..., ...fields}. Admins only; post_input() checks the CSRF token.
run_api(function () {
    $admin = require_admin_api();
    $in    = post_input();
    $uid   = $admin['id'];
    $extra = [];
    switch ($in['action'] ?? '') {
        case 'record_new':
            $t = create_test_record($uid, $in);
            notify_team('tests', $t['code'] . ': ' . ucfirst($t['status']), $t['parameter'] . ' ' . $t['result'] . ' on ' . $t['batch'] . '.', 'test:' . $t['code']);
            $message = $t['code'] . ' saved (' . ucfirst($t['status']) . ').';
            $extra   = ['id' => $t['id']];
            break;
        case 'record_update': $message = update_record($uid, $in); break;
        case 'record_delete': $message = delete_record($uid, $in); break;
        case 'batch_new':     $message = admin_create_batch($uid, $in); break;
        case 'batch_update':  $message = save_batch($uid, $in); break;
        case 'batch_delete':  $message = delete_batch($uid, $in); break;
        case 'config_new':    $message = save_config($uid, $in, 'create'); break;
        case 'config_update': $message = save_config($uid, $in, 'edit'); break;
        case 'config_delete': $message = save_config($uid, $in, 'delete'); break;
        case 'remark':        $message = add_test_remark((int) ($in['id'] ?? 0), $uid, (string) ($in['body'] ?? '')); break;
        default:              throw new ApiError('Unknown action.', 422);
    }
    json_out(['message' => $message] + $extra);
});
