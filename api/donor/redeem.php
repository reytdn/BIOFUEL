<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';

// POST {"reward_id":1}
run_api(function () {
    $user = require_role_api('donor');
    $in = post_input();
    json_out(redeem_reward($user['id'], (int) ($in['reward_id'] ?? 0)), 201);
});
