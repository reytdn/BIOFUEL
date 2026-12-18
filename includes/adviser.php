<?php
declare(strict_types=1);

/**
 * Adviser dashboard data (adviser/dashboard.php, polled through api/adviser/dashboard.php).
 *
 * The testing tables do not exist yet, so every list below is empty and every count is 0. The page already draws all of
 * it, so wiring the real data later means filling in the marked spots in adviser_dashboard() and nothing else: keep the
 * keys and the shape of each row the same and the screen updates by itself.
 */

require_once __DIR__ . '/db.php';

/** Passing-rate groupings shown in the "By ..." dropdown (key => bar labels, in display order). */
const ADVISER_RATE_GROUPS = [
    'category' => ['Feedstock', 'Biodiesel', 'Engine', 'Emissions'],
    'blend'    => ['Biodiesel B5', 'Biodiesel B10', 'Biodiesel B20', 'Biodiesel B100'],
];

/** Periods in the "Last ..." dropdown (key = number of days). */
const ADVISER_RATE_RANGES = [7, 30, 90, 365];

/**
 * Everything the dashboard shows. $group is a key of ADVISER_RATE_GROUPS, $days one of ADVISER_RATE_RANGES.
 *
 * Row shapes (what the page expects):
 *   batches      [ 'code' => 'UCO-26-0002', 'source' => 'BIN-001', 'tests_done' => 11, 'tests_total' => 11,
 *                  'failing' => 0, 'waiting_days' => 15, 'status' => 'pending' | 'on_hold' ]
 *   failed_tests [ 'name' => 'Brake horsepower', 'batch' => 'UCO-26-0007', 'at' => '2026-10-05 08:15:00',
 *                  'value' => '102', 'unit' => 'BHP' ]            (unit may be '' - the mock shows '45%' for smoke opacity)
 *   activity     [ 'text' => 'You released UCO-26-0013', 'at' => '2026-10-05 08:15:00' ]
 *   rates        [ 'label' => 'Biodiesel B5', 'rate' => 90 ]       (rate = percent passed, or null when nothing was tested)
 */
function adviser_dashboard(string $group, int $days): array
{
    if (!isset(ADVISER_RATE_GROUPS[$group])) {
        $group = 'category';
    }
    if (!in_array($days, ADVISER_RATE_RANGES, true)) {
        $days = 30;
    }

    // TODO(testing tables): counts of test records, passed tests and failed tests.
    $stats = ['records' => 0, 'passed' => 0, 'failed' => 0];

    // TODO(testing tables): batches still waiting for a decision, oldest first.
    $batches = [];

    // TODO(testing tables): the latest failed tests, newest first (the card shows about 5).
    $failed = [];

    // TODO(testing tables): the latest activity (releases, recorded tests, remarks), newest first (about 5).
    $activity = [];

    // TODO(testing tables): percent of tests passed in the last $days days, per label of the chosen group.
    $rates = [];
    foreach (ADVISER_RATE_GROUPS[$group] as $label) {
        $rates[] = ['label' => $label, 'rate' => null];
    }

    return [
        'stats'        => $stats,
        'batches'      => $batches,
        'failed_tests' => $failed,
        'activity'     => $activity,
        'passing_rate' => ['group' => $group, 'days' => $days, 'rows' => $rates],
    ];
}
