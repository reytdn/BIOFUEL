<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';
require_once __DIR__ . '/../../includes/sensor.php';

// GET api/donor/state.php  ->  every figure on the donor pages, for the signed-in donor only
run_api(function () {
    $user = require_role_api('donor');
    session_write_close();
    sync_sensor();
    json_out(donor_state($user['id']));
});
