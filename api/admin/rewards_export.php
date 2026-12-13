<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/rewards_admin.php';

// GET api/admin/rewards_export.php?type=donors|claims&range=week|month|all  ->  CSV download
run_api(function () {
    require_admin_api();
    session_write_close();

    $type = (string) ($_GET['type'] ?? 'donors');
    if (!in_array($type, ['donors', 'claims'], true)) {
        json_error('Unknown export.', 422);
    }
    $range = (string) ($_GET['range'] ?? 'month');
    $state = admin_rewards_state($range);

    $lines = "\xEF\xBB\xBF";   // BOM so Excel reads UTF-8 (the peso sign) correctly
    if ($type === 'donors') {
        $lines .= csv_row(['Rank', 'Donor ID', 'Affiliation', 'Contact name', 'Email', 'Liters (' . $range . ')', 'Points (' . $range . ')', 'Balance', 'Lifetime points', 'Tier']);
        foreach ($state['donors'] as $d) {
            $lines .= csv_row([$d['rank'], $d['code'], $d['name'], $d['person'], $d['email'], $d['liters'], $d['points'], $d['balance'], $d['lifetime'], $d['tier']]);
        }
        $file = 'bioloop-donors-' . $range . '-' . date('Ymd') . '.csv';
    } else {
        $lines .= csv_row(['Claim code', 'Donor ID', 'Affiliation', 'Contact name', 'Reward', 'Cost (pts)', 'Status', 'Redeemed at', 'Handled at']);
        $rows = db()->query(
            "SELECT c.claim_code, a.account_code, f.affiliation_name, a.first_name, a.last_name, c.reward_name, c.cost, c.status, c.created_at, c.handled_at
               FROM reward_claim c
               JOIN donor_accounts a ON a.credential_id = c.donor_id
               JOIN affiliation f    ON f.affiliation_id = a.affiliation_id
              ORDER BY c.created_at DESC, c.claim_id DESC"
        )->fetchAll();
        foreach ($rows as $r) {
            $lines .= csv_row([$r['claim_code'], $r['account_code'], $r['affiliation_name'], donor_full_name($r), $r['reward_name'], $r['cost'], $r['status'], $r['created_at'], $r['handled_at'] ?? '']);
        }
        $file = 'bioloop-redemptions-' . date('Ymd') . '.csv';
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $file . '"');
    header('Cache-Control: no-store');
    echo $lines;
    exit;
});
