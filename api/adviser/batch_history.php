<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/batch_profile.php';

// GET api/adviser/batch_history.php?q=&days=30&source=&stage=&page=1&batch=UCO-26-0001  ->  one page of batches + the profile of one. Read-only, advisers only.
run_api(function () {
    require_role_api('adviser');
    session_write_close();   // polling must not hold the session lock

    json_out(batch_history(
        mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 30),
        (int) ($_GET['days'] ?? 30),
        mb_substr((string) ($_GET['source'] ?? ''), 0, 20),
        (string) ($_GET['stage'] ?? ''),
        (int) ($_GET['page'] ?? 1),
        mb_substr(trim((string) ($_GET['batch'] ?? '')), 0, 20)
    ));
});
