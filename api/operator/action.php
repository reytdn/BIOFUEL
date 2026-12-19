<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/operator.php';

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
            $message = log_pickup($user['id'], strtoupper((string) ($in['bin_code'] ?? '')), $optional('weight_kg', 0.01, 100000, 'Collected weight'), (string) ($in['note'] ?? ''));
            break;
        case 'bin_status':
            $message = set_bin_status($user['id'], strtoupper((string) ($in['bin_code'] ?? '')), (string) ($in['status'] ?? ''));
            break;
        case 'batch_new':
            $bins = is_array($in['bins'] ?? null) ? $in['bins'] : [];
            $message = create_batch($user['id'], $optional('liters', 1, 10000, 'Volume'), array_map(fn ($c) => strtoupper((string) $c), $bins));
            break;
        case 'batch_advance':
            $message = advance_batch($id, (int) ($in['stage'] ?? -1), $user['id']);
            break;
        case 'batch_ffa':
            $message = save_ffa($id, $number('ffa', 0, 100, 'FFA (%)'), $user['id']);
            break;
        case 'test_save':
            $batch = find_batch((string) ($in['batch_code'] ?? ''));
            if (!$batch) {
                json_error('Choose a batch.', 422);
            }
            $message = record_test($user['id'], (int) $batch['batch_id'], (string) ($in['stage'] ?? ''), $in);
            break;
        case 'test_review':
            $message = request_technical_review($user['id'], $id);
            break;
        case 'delivery_new':
            $date = (string) ($in['date'] ?? '');
            if (parse_ymd($date) === null || $date < date('Y-m-d')) {
                json_error('Choose today or a later date.', 422);
            }
            $message = create_delivery($user['id'], (string) ($in['type'] ?? ''), is_array($in['references'] ?? null) ? $in['references'] : (string) ($in['reference'] ?? ''), trim((string) ($in['destination'] ?? '')), $date);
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
