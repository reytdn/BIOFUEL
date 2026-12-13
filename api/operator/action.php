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

    switch ($in['action'] ?? '') {
        case 'verify':
            $message = review_deposit($user['id'], $id, true, (int) ($in['deposit_id'] ?? 0));   // the detected deposit the operator matched
            break;
        case 'reject':
            $message = review_deposit($user['id'], $id, false, 0);
            break;
        case 'pickup':
            $message = log_pickup($user['id'], strtoupper((string) ($in['bin_code'] ?? '')));
            break;
        case 'batch_new':
            $message = create_batch($user['id'], $number('liters', 1, 10000, 'Volume'));
            break;
        case 'batch_advance':
            $message = advance_batch($id, (int) ($in['stage'] ?? -1));
            break;
        case 'batch_ffa':
            $message = save_ffa($id, $number('ffa', 0, 100, 'FFA (%)'));
            break;
        case 'delivery_new':
            $destination = trim((string) ($in['destination'] ?? ''));
            if ($destination === '' || mb_strlen($destination) > 100) {
                json_error('Enter a destination (up to 100 characters).', 422);
            }
            $date = (string) ($in['date'] ?? '');
            if (parse_ymd($date) === null || $date < date('Y-m-d')) {
                json_error('Choose today or a later date.', 422);
            }
            $message = create_delivery($user['id'], $destination, $number('liters', 1, 10000, 'Volume'), $date);
            break;
        case 'delivery_advance':
            $message = advance_delivery($id, (string) ($in['status'] ?? ''));
            break;
        default:
            json_error('Unknown action.', 422);
    }
    json_out(['message' => $message]);
});
