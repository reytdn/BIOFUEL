<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/donor.php';

// POST {"action":"read","id":3}  or  {"action":"read_all"}
run_api(function () {
    $user = require_role_api('donor');
    $in = post_input();

    $sql    = 'UPDATE notification SET read_at = ? WHERE donor_id = ? AND read_at IS NULL';
    $params = [now_sql(), $user['id']];
    if (($in['action'] ?? '') === 'read') {
        $sql     .= ' AND notification_id = ?';
        $params[] = (int) ($in['id'] ?? 0);
    } elseif (($in['action'] ?? '') !== 'read_all') {
        json_error('Unknown action.', 422);
    }
    db()->prepare($sql)->execute($params);
    json_out(['ok' => true]);
});
