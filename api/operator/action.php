<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/operator.php';
require_once __DIR__ . '/../../includes/batch_process.php';

// POST {"action": "...", ...}  ->  {"message": "..."}
run_api(function () {
    $user = require_role_api('operator');
    $in = post_input();

    $number = function (string $key, float $min, float $max, string $label) use ($in): float {
        $v = is_numeric($in[$key] ?? null) ? round((float) $in[$key], 2) : null;
        if ($v === null || $v < $min || $v > $max) {
            json_error("{$label} must be from {$min} to {$max}.", 422);
        }
        return $v;
    };
    $id = (int) ($in['id'] ?? 0);

    $optional = fn (string $key, float $min, float $max, string $label): ?float => (($in[$key] ?? '') === '' || ($in[$key] ?? null) === null) ? null : $number($key, $min, $max, $label);

    switch ($in['action'] ?? '') {
        case 'verify':
            $message = review_deposit($user['id'], $id, true, (int) ($in['deposit_id'] ?? 0));   // the detected deposit the operator matched
            break;
        case 'reject':
            $message = review_deposit($user['id'], $id, false, 0);
            break;
        case 'pickup':
            $message = log_pickup($user['id'], strtoupper((string) ($in['bin_code'] ?? '')), $optional('weight_kg', 0.01, 100000, 'Collected weight'), (string) ($in['note'] ?? ''), strtoupper((string) ($in['pickup_code'] ?? '')), !in_array($in['emptied'] ?? true, [false, 0, '0', 'false'], true));
            break;
        case 'pickup_enroute':
        case 'pickup_reschedule':
        case 'pickup_cancel':
            $message = update_pickup($user['id'], strtoupper((string) ($in['pickup_code'] ?? '')), substr((string) $in['action'], 7), $in);
            break;
        case 'bin_status':
            $message = set_bin_status($user['id'], strtoupper((string) ($in['bin_code'] ?? '')), (string) ($in['status'] ?? ''));
            break;
        case 'batch_new':
            $message = create_batch($user['id'], (string) ($in['date'] ?? ''), is_array($in['sources'] ?? null) ? $in['sources'] : []);
            break;
        case 'batch_advance':
            $message = advance_batch($id, (int) ($in['stage'] ?? -1), $user['id']);
            break;
        case 'batch_process':
            $message = save_batch_process($user['id'], strtoupper((string) ($in['code'] ?? '')), $in);
            break;
        case 'test_save':
            $message = save_test_record($user['id'], $in);
            break;
        case 'test_remark':
            $message = add_test_remark($id, $user['id'], (string) ($in['body'] ?? ''));
            break;
        case 'delivery_new':
            $date = (string) ($in['date'] ?? '');
            if (parse_ymd($date) === null || $date < date('Y-m-d')) {
                json_error('Choose today or a later date.', 422);
            }
            $message = create_delivery($user['id'], is_array($in['references'] ?? null) ? $in['references'] : (string) ($in['reference'] ?? ''), trim((string) ($in['destination'] ?? '')), $date);
            break;
        case 'delivery_advance':
            $message = advance_delivery($id, (string) ($in['status'] ?? ''), $user['id']);
            break;
        case 'notifications_read':
            $message = mark_notifications_read($user['id'], $id);
            break;
        default:
            json_error('Unknown action.', 422);
    }
    json_out(['message' => $message]);
});
