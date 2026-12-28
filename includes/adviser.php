<?php
declare(strict_types=1);

/**
 * Adviser dashboard data (adviser/dashboard.php, polled through api/adviser/dashboard.php).
 *
 * Reads batch, batch_source, test_record and test_remark (database/testing.sql). Pass/fail is never stored; it is derived
 * from result and limit by test_status_sql(). A batch's "current" results are the latest record of each test (same
 * category, blend and parameter), so a re-test replaces the failed attempt instead of counting twice.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/testing.php';

/** Passing-rate groupings shown in the "By ..." dropdown (key => [bar label => value stored in the database]). */
const ADVISER_RATE_GROUPS = [
    'category' => ['Feedstock' => 'Feedstock', 'Biodiesel' => 'Biodiesel', 'Engine' => 'Engine', 'Emissions' => 'Emissions'],
    'blend'    => ['Biodiesel B5' => 'B5', 'Biodiesel B10' => 'B10', 'Biodiesel B20' => 'B20', 'Biodiesel B100' => 'B100'],
];
const ADVISER_RATE_COLUMN = ['category' => 'test_category', 'blend' => 'biodiesel_blend'];

/** Periods in the "Last ..." dropdown (key = number of days). */
const ADVISER_RATE_RANGES = [7, 30, 90, 365];

/** Batches listed under "Batches to review" (oldest first). */
const ADVISER_BATCH_LIMIT = 10;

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
function adviser_dashboard(string $group, int $days, int $viewerId = 0): array
{
    if (!isset(ADVISER_RATE_GROUPS[$group])) {
        $group = 'category';
    }
    if (!in_array($days, ADVISER_RATE_RANGES, true)) {
        $days = 30;
    }
    $pdo    = db();
    $status = test_status_sql('t');

    // All-time counts.
    $r = $pdo->query("SELECT COUNT(*) AS n, COALESCE(SUM($status = 'pass'), 0) AS p, COALESCE(SUM($status = 'fail'), 0) AS f FROM v_test_record t")->fetch();
    $stats = ['records' => (int) $r['n'], 'passed' => (int) $r['p'], 'failed' => (int) $r['f']];

    // Batches that have not been released, oldest first. "Current" = no newer record of the same test on the same batch.
    $same = "n.tested_batch_id = t.tested_batch_id AND n.test_category = t.test_category
             AND n.biodiesel_blend <=> t.biodiesel_blend AND n.test_parameter = t.test_parameter AND n.test_id > t.test_id";
    $s = $pdo->prepare(
        "SELECT b.batch_id, b.batch_code, b.created_at,
                (SELECT GROUP_CONCAT(DISTINCT bn.bin_code ORDER BY bn.bin_code SEPARATOR ', ')
                   FROM batch_source bs JOIN pickup_request p ON p.pickup_id = bs.pickup_id JOIN bin bn ON bn.bin_id = p.pickup_bin_id
                  WHERE bs.batch_id = b.batch_id) AS source,
                (SELECT COUNT(DISTINCT t.parameter_id) FROM v_test_record t JOIN test_parameter q ON q.parameter_id = t.parameter_id
                  WHERE t.tested_batch_id = b.batch_id AND q.is_required = 1) AS done,
                (SELECT decision FROM batch_decision x WHERE x.batch_id = b.batch_id) AS decision,
                (SELECT COUNT(*) FROM v_test_record t WHERE t.tested_batch_id = b.batch_id AND $status = 'fail' AND NOT EXISTS (SELECT 1 FROM v_test_record n WHERE $same)) AS failing
           FROM batch b WHERE b.stage < ? ORDER BY b.created_at, b.batch_id LIMIT " . ADVISER_BATCH_LIMIT
    );
    $s->execute([BATCH_RELEASE_STAGE]);
    $batches = array_map(fn ($b) => [
        'code'         => $b['batch_code'],
        'source'       => $b['source'] ?? '',
        'tests_done'   => (int) $b['done'],
        'tests_total'  => batch_required_tests(),
        'failing'      => (int) $b['failing'],
        'waiting_days' => max(0, (int) floor((time() - strtotime($b['created_at'])) / 86400)),
        'status'       => $b['decision'] ?? 'pending',   // the admin's clearance decision (batch_decision)
    ], $s->fetchAll());

    // Latest failed tests.
    $failed = array_map(fn ($f) => [
        'name' => $f['test_parameter'], 'batch' => $f['batch_code'], 'at' => $f['created_at'],
        'value' => trim_decimal($f['test_result']), 'unit' => (string) $f['test_unit'],
    ], $pdo->query(
        "SELECT t.test_parameter, t.test_result, t.test_unit, t.created_at, b.batch_code
           FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id
          WHERE $status = 'fail' ORDER BY t.created_at DESC, t.test_id DESC LIMIT 5"
    )->fetchAll());

    // Recent activity: tests recorded (grouped per person, batch and day) and remarks added.
    $person = "COALESCE(CONCAT(ad.first_name, ' ', ad.last_name), CONCAT(op.first_name, ' ', op.last_name), CONCAT(am.first_name, ' ', am.last_name), 'Someone')";
    $joins  = "LEFT JOIN adviser_accounts ad ON ad.credential_id = %1\$s LEFT JOIN operator_accounts op ON op.credential_id = %1\$s LEFT JOIN admin_accounts am ON am.credential_id = %1\$s";
    $events = [];
    foreach ($pdo->query(
        "SELECT $person AS who, t.created_by AS uid, b.batch_code, COUNT(*) AS n, MAX(t.created_at) AS at
           FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id " . sprintf($joins, 't.created_by') . "
          GROUP BY t.created_by, b.batch_id, DATE(t.created_at), who, b.batch_code ORDER BY at DESC LIMIT 5"
    )->fetchAll() as $e) {
        $events[] = ['text' => ((int) $e['uid'] === $viewerId ? 'You' : $e['who']) . ' recorded ' . $e['n'] . ' test' . ($e['n'] == 1 ? '' : 's') . ' on ' . $e['batch_code'], 'at' => $e['at']];
    }
    foreach ($pdo->query(
        "SELECT $person AS who, r.author_id AS uid, b.batch_code, r.created_at AS at
           FROM test_remark r JOIN v_test_record t ON t.test_id = r.test_id JOIN batch b ON b.batch_id = t.tested_batch_id " . sprintf($joins, 'r.author_id') . "
          ORDER BY r.created_at DESC, r.remark_id DESC LIMIT 5"
    )->fetchAll() as $e) {
        $events[] = ['text' => ((int) $e['uid'] === $viewerId ? 'You' : $e['who']) . ' added a remark on ' . $e['batch_code'], 'at' => $e['at']];
    }
    usort($events, fn ($a, $b) => strcmp($b['at'], $a['at']));
    $activity = array_slice($events, 0, 5);

    // Passing rate per label of the chosen group, over the last $days days.
    $col = ADVISER_RATE_COLUMN[$group];
    $s = $pdo->prepare("SELECT t.$col AS k, COUNT(*) AS n, SUM($status = 'pass') AS p FROM v_test_record t WHERE t.created_at >= ? GROUP BY t.$col");
    $s->execute([date('Y-m-d H:i:s', strtotime("-{$days} days"))]);
    $byKey = [];
    foreach ($s->fetchAll() as $r) {
        $byKey[$r['k']] = $r;
    }
    $rates = [];
    foreach (ADVISER_RATE_GROUPS[$group] as $label => $value) {
        $r = $byKey[$value] ?? null;
        $rates[] = ['label' => $label, 'rate' => $r ? (int) round(100 * $r['p'] / $r['n']) : null];
    }

    return [
        'stats'        => $stats,
        'batches'      => $batches,
        'failed_tests' => $failed,
        'activity'     => $activity,
        'passing_rate' => ['group' => $group, 'days' => $days, 'rows' => $rates],
    ];
}
