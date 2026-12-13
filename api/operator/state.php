<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/operator.php';

// GET api/operator/state.php  ->  bins, deposits to verify, batches and deliveries
run_api(function () {
    require_role_api('operator');
    session_write_close();
    sync_sensor();
    json_out(operator_state());
});
