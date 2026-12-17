<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';

// POST {"bin_code":"BIN-001"}  ->  records the donor's QR scan. It waits for an operator to match it
// with the deposit the bin's sensor detected.
run_api(function () {
    $user = require_role_api('donor');
    $in = post_input();

    $binCode = strtoupper(trim((string) ($in['bin_code'] ?? '')));
    if (!preg_match('/^[A-Z0-9-]{1,10}$/', $binCode)) {
        json_error('Choose a bin.', 422);
    }
    json_out(['code' => record_donor_deposit($user['id'], $binCode), 'bin_code' => $binCode], 201);
});
