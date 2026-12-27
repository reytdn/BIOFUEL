<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/batch_profile.php';

// GET api/adviser/batch_report.php?batch=UCO-26-0007&categories=Feedstock,Biodiesel&status=&days=0&remarks=  ->  the report of one batch. Read-only, advisers only.
run_api(function () {
    $user = require_role_api('adviser');
    session_write_close();

    $report = batch_report(
        mb_substr(trim((string) ($_GET['batch'] ?? '')), 0, 20),
        array_filter(explode(',', (string) ($_GET['categories'] ?? ''))),
        in_array($_GET['status'] ?? '', ['pass', 'fail'], true) ? $_GET['status'] : '',
        in_array((int) ($_GET['days'] ?? 0), HISTORY_RANGES, true) ? (int) ($_GET['days'] ?? 0) : 0,
        in_array($_GET['remarks'] ?? '', ['with', 'without'], true) ? $_GET['remarks'] : '',
        $user['id']
    );
    if ($report === null) {
        json_error('That batch no longer exists.', 404);
    }
    json_out($report);
});
