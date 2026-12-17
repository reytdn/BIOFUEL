<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/logistics_admin.php';

// POST {"action": "...", ...}  ->  {"message": "..."}
run_api(function () {
    $admin = require_admin_api();
    $in    = post_input();
    switch ($in['action'] ?? '') {
        case 'order_new':
            $date = (string) ($in['date'] ?? '');
            if (parse_ymd($date) === null || $date < date('Y-m-d')) {
                json_error('Choose today or a later date.', 422);
            }
            $message = create_delivery($admin['id'], (string) ($in['type'] ?? ''), (string) ($in['reference'] ?? ''), trim((string) ($in['destination'] ?? '')), $date);
            break;
        case 'order_advance':
            $message = advance_delivery((int) ($in['id'] ?? 0), (string) ($in['status'] ?? ''), $admin['id']);
            break;
        case 'batch_release':
            $message = release_batch($admin['id'], (int) ($in['id'] ?? 0));
            break;
        default:
            json_error('Unknown action.', 422);
    }
    json_out(['message' => $message]);
});
