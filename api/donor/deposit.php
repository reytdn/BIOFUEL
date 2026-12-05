<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';

// POST {"bin_id":"BIN-001","liters":2.5}  ->  records a deposit that waits for verification
run_api(function () {
    $user = require_role_api('donor');
    $in = post_input();

    $binId = strtoupper(trim((string) ($in['bin_id'] ?? '')));
    if (!preg_match('/^[A-Z0-9-]{1,10}$/', $binId)) {
        json_error('Choose a bin.', 422);
    }
    $liters = is_numeric($in['liters'] ?? null) ? round((float) $in['liters'], 2) : 0.0;
    if ($liters < DEPOSIT_MIN_LITERS || $liters > DEPOSIT_MAX_LITERS) {
        json_error('Enter a volume from ' . DEPOSIT_MIN_LITERS . ' to ' . DEPOSIT_MAX_LITERS . ' liters.', 422);
    }
    json_out(['code' => record_donor_deposit($user['id'], $binId, $liters), 'bin_id' => $binId, 'liters' => $liters], 201);
});
