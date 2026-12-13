<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/user_admin.php';

// GET api/admin/users.php?q=&role=&status=  ->  summary, requests, password requests, accounts, activity
run_api(function () {
    $admin = require_admin_api();
    session_write_close();   // polling must not block other requests
    json_out(um_state(
        $admin['id'],
        (string) ($_GET['q'] ?? ''),
        (string) ($_GET['role'] ?? ''),
        (string) ($_GET['status'] ?? '')
    ));
});
