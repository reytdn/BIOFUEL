<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';

// POST {"key":"sms|in_app|reward_reminders","value":true}
run_api(function () {
    $user = require_role_api('donor');
    $in = post_input();

    $key = (string) ($in['key'] ?? '');
    if (!in_array($key, ['sms', 'in_app', 'reward_reminders'], true)) {
        json_error('Unknown setting.', 422);
    }
    $alerts       = donor_alerts($user['id']);
    $alerts[$key] = !empty($in['value']);

    db()->prepare(
        'INSERT INTO donor_alert_setting (donor_id, sms, in_app, reward_reminders) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE sms = VALUES(sms), in_app = VALUES(in_app), reward_reminders = VALUES(reward_reminders)'
    )->execute([$user['id'], (int) $alerts['sms'], (int) $alerts['in_app'], (int) $alerts['reward_reminders']]);

    json_out(['alerts' => $alerts]);
});
