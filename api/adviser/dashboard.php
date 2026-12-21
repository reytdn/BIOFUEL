<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/adviser.php';

// GET api/adviser/dashboard.php?group=category|blend&days=7|30|90|365  ->  counts, batches to review, failed tests,
// recent activity and the passing rate. Read-only, advisers only.
run_api(function () {
    $user = require_role_api('adviser');
    $viewer = (int) $user['id'];
    session_write_close();   // polling must not hold the session lock

    $group = (string) ($_GET['group'] ?? 'category');
    $days  = (int) ($_GET['days'] ?? 30);
    json_out(adviser_dashboard($group, $days, $viewer));
});
