<?php
declare(strict_types=1);

/**
 * Reward settings the admin can change: the points rule and the donor tiers.
 * Falls back to config.php / built-in defaults when database/donor_rewards_admin.sql has not been run yet.
 * Used by the donor portal, the operator's verification and the admin page, so all three always agree.
 */

require_once __DIR__ . '/db.php';

/** Prefixes of the reference code given to refund and adjustment rows (just a readable code now: the kind is in type_id). */
const REFUND_PREFIX = 'REF-';   // points returned when the admin cancels a redemption
const ADJUST_PREFIX = 'ADJ-';   // manual admin adjustment

/** BioPoints a donor earns for each verified liter. */
function points_per_liter(): int
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $v = db()->query("SELECT setting_value FROM app_setting WHERE setting_key = 'points_per_liter'")->fetchColumn();
        $cached = ($v !== false && (int) $v > 0) ? (int) $v : POINTS_PER_LITER;
    } catch (PDOException $e) {
        $cached = POINTS_PER_LITER;
    }
    return $cached;
}

/** Tiers from lowest to highest: [['id' => 1, 'name' => 'Bronze', 'min' => 0], ...] */
function reward_tiers(): array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    try {
        $rows = db()->query('SELECT tier_id, tier_name, min_points FROM reward_tier ORDER BY min_points')->fetchAll();
    } catch (PDOException $e) {
        $rows = [];
    }
    if (!$rows) {
        $rows = [
            ['tier_id' => 0, 'tier_name' => 'Bronze', 'min_points' => 0],
            ['tier_id' => 0, 'tier_name' => 'Silver', 'min_points' => 150],
            ['tier_id' => 0, 'tier_name' => 'Gold',   'min_points' => 200],
        ];
    }
    $cached = array_map(fn ($r) => ['id' => (int) $r['tier_id'], 'name' => $r['tier_name'], 'min' => (int) $r['min_points']], $rows);
    return $cached;
}

/** The tier a donor with $earned lifetime points is in. */
function tier_for(int $earned): array
{
    $tiers   = reward_tiers();
    $current = $tiers[0];
    foreach ($tiers as $t) {
        if ($earned >= $t['min']) {
            $current = $t;
        }
    }
    return $current;
}

/** The next tier up, or null when already at the top. */
function next_tier_for(int $earned): ?array
{
    foreach (reward_tiers() as $t) {
        if ($t['min'] > $earned) {
            return $t;
        }
    }
    return null;
}

/** SQL for "points the donor earned": positive rows whose type counts as earned (see ledger_entry_type). Use on point_ledger. */
const EARNED_SQL = "delta > 0 AND type_id IN (SELECT type_id FROM ledger_entry_type WHERE counts_as_earned = 1)";

/** The type_id of a point_ledger row kind: deposit, redemption, refund or adjustment. */
function ledger_type(string $name): int
{
    static $ids = null;
    $ids ??= db()->query('SELECT type_name, type_id FROM ledger_entry_type')->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!isset($ids[$name])) {
        throw new RuntimeException("Unknown ledger entry type: {$name}");
    }
    return (int) $ids[$name];
}
