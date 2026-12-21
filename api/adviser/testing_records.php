<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/testing.php';

// GET api/adviser/testing_records.php?q=&days=30&category=&status=&page=1  ->  one page of testing records. Read-only, advisers only.
run_api(function () {
    $user = require_role_api('adviser');
    session_write_close();   // polling must not hold the session lock

    json_out(testing_records(
        mb_substr(trim((string) ($_GET["q"] ?? "")), 0, 30),
        (int) ($_GET['days'] ?? 30),
        (string) ($_GET['category'] ?? ''),
        (string) ($_GET['status'] ?? ''),
        (int) ($_GET['page'] ?? 1),
        $user['id']
    ));
});
