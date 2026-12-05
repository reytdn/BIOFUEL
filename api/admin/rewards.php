<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/rewards_admin.php';

// GET api/admin/rewards.php?range=week|month|all  ->  stats, donors, rewards, claims, rule
run_api(function () {
    require_admin_api();
    session_write_close();   // polling must not block other requests
    json_out(admin_rewards_state((string) ($_GET['range'] ?? 'month')));
});
