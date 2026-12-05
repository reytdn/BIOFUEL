<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/rewards_admin.php';

// POST {"action": "...", ...}  ->  {"message": "..."}
run_api(function () {
    $admin = require_admin_api();
    $in = post_input();
    $adminId = $admin['id'];
    $id = (int) ($in['id'] ?? 0);

    switch ($in['action'] ?? '') {
        case 'reward_save':
            $stockRaw = $in['stock'] ?? null;
            $stock = ($stockRaw === null || $stockRaw === '') ? null : (is_numeric($stockRaw) ? (int) $stockRaw : -1);
            $message = save_reward(
                $adminId,
                $id > 0 ? $id : null,
                (string) ($in['name'] ?? ''),
                is_numeric($in['cost'] ?? null) ? (int) $in['cost'] : 0,
                (string) ($in['description'] ?? ''),
                $stock,
                !empty($in['active'])
            );
            break;
        case 'reward_toggle':
            $message = set_reward_active($adminId, $id, !empty($in['active']));
            break;
        case 'reward_delete':
            $message = delete_reward($id);
            break;
        case 'rule_save':
            $tiers = is_array($in['tiers'] ?? null) ? $in['tiers'] : [];
            $message = save_rule($adminId, is_numeric($in['points_per_liter'] ?? null) ? (int) $in['points_per_liter'] : 0, $tiers);
            break;
        case 'claim_update':
            $message = update_claim($adminId, $id, (string) ($in['status'] ?? ''));
            break;
        case 'points_adjust':
            $message = adjust_points(
                $adminId,
                (string) ($in['donor_id'] ?? ''),
                is_numeric($in['delta'] ?? null) ? (int) $in['delta'] : 0,
                (string) ($in['reason'] ?? '')
            );
            break;
        default:
            json_error('Unknown action.', 422);
    }
    json_out(['message' => $message]);
});
