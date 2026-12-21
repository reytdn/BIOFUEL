<?php
declare(strict_types=1);

/**
 * Bin health is CALCULATED, never stored: it comes from data that already exists
 * (online/offline status and how full the bin is), so a saved copy would only go stale.
 * Everything that shows a bin's health (dashboard, bin monitoring, later reports) uses
 * these two functions, so the rules live in one place.
 */

function fill_percent(float $volume, float $capacity): int
{
    return $capacity > 0 ? (int) round($volume / $capacity * 100) : 0;
}

/**
 * maintenance    -> Maintenance (an operator took the bin out of service)
 * offline        -> Offline (the fill reading is stale, so it doesn't matter)
 * online, >= 80% -> Near capacity   (threshold: BIN_NEAR_CAPACITY_PCT in config.php)
 * online, below  -> Optimal
 *
 * @return array{key: string, label: string}
 */
function bin_health(string $status, int $fillPct): array
{
    if ($status === 'maintenance') {
        return ['key' => 'maintenance', 'label' => 'Maintenance'];
    }
    if ($status !== 'online') {
        return ['key' => 'offline', 'label' => 'Offline'];
    }
    if ($fillPct >= BIN_NEAR_CAPACITY_PCT) {
        return ['key' => 'near_capacity', 'label' => 'Near capacity'];
    }
    return ['key' => 'optimal', 'label' => 'Optimal'];
}
