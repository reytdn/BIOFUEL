<?php
declare(strict_types=1);

/**
 * Batch profile, history and report (adviser Batch History and Reports pages).
 *
 * Read-only. It shows what the admin records under Testing Records > Batches:
 *   batch_profile (appearance, yields), batch_step + batch_reagent (process), v_test_record (FFA), batch_source (pickups).
 * Oil and yields are shown in kg, the same unit the admin enters them in.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/testing.php';
require_once __DIR__ . '/bins.php';   // LITERS_TO_KG

const HISTORY_PER_PAGE = 9;
const HISTORY_RANGES   = [7, 30, 90, 365, 0];   // days back (by date converted); 0 = all time

/** Clearance (the same four values as the admin's Testing Records > Batches) => [label shown, pill class]. */
const BATCH_STATUS_UI = ['pending' => ['Pending', 'tag-pending'], 'on_hold' => ['On Hold', 'tag-hold'], 'released' => ['Released', 'tag-ok'], 'rejected' => ['Rejected', 'tag-fail']];

/** SQL: a batch's clearance. Released = stage Release; On Hold / Rejected = a batch_decision row; otherwise Pending. */
function batch_clearance_sql(string $b = 'b'): string
{
    return "(CASE WHEN {$b}.stage = " . BATCH_RELEASE_STAGE . " THEN 'released'
                  ELSE COALESCE((SELECT d.decision FROM batch_decision d WHERE d.batch_id = {$b}.batch_id), 'pending') END)";
}

/** '56.40' -> '56.4', null stays null */
function dec_or_null(mixed $v): ?string
{
    return $v === null ? null : trim_decimal((string) $v);
}

/** Stored litres -> kg, one decimal. */
function uco_kg(mixed $liters): string
{
    return trim_decimal(number_format((float) $liters * LITERS_TO_KG, 2, '.', ''));
}

/** FAME conversion in percent (biodiesel kg over starting UCO kg), or null until a yield is recorded. */
function fame_conversion(mixed $biodieselKg, mixed $liters): ?string
{
    if ($biodieselKg === null || (float) $liters <= 0) {
        return null;
    }
    return trim_decimal(number_format(100 * (float) $biodieselKg / ((float) $liters * LITERS_TO_KG), 0, '.', ''));
}

/** SQL: the bins a batch was made from, comma separated. */
function batch_sources_sql(string $b = 'b'): string
{
    return "(SELECT GROUP_CONCAT(DISTINCT bn.bin_code ORDER BY bn.bin_code SEPARATOR ',')
               FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id JOIN bin bn ON bn.bin_id = pr.pickup_bin_id
              WHERE bs.batch_id = {$b}.batch_id)";
}

/** SQL: the latest result of the profile's FFA test in one category. */
function batch_ffa_sql(string $category, string $b = 'b'): string
{
    // Both FFA figures are tests flagged in Configuration (test_parameter.batch_field): 'ffa' = initial FFA of the oil, 'post_ffa' = FFA of the finished biodiesel.
    $match = "t.batch_field = '" . ($category === 'Biodiesel' ? 'post_ffa' : 'ffa') . "'";
    return "(SELECT t.test_result FROM v_test_record t WHERE t.tested_batch_id = {$b}.batch_id AND {$match}
              ORDER BY t.created_at DESC, t.test_id DESC LIMIT 1)";
}

/**
 * The full profile of one batch (null if there is no such batch).
 *   code, status [stage, label, tone],
 *   general      [collected_from, collected_to (Y-m-d or null), converted (Y-m-d)]
 *   feedstock    [sources[], starting_kg, initial_ffa, appearance]
 *   esterification, transesterification   null when that step was not done, else the step's settings
 *   output       [biodiesel_kg, glycerol_kg, post_ffa, conversion]       (null = not recorded yet)
 */
function batch_profile(string $code): ?array
{
    $pdo = db();
    $s = $pdo->prepare(
        'SELECT b.batch_id, b.batch_code, b.liters, b.stage, ' . batch_clearance_sql() . ' AS clearance, b.created_at, p.appearance, p.biodiesel_kg, p.glycerol_kg,
                ' . batch_sources_sql() . ' AS sources,
                (SELECT MIN(pr.pickup_collected_time) FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id WHERE bs.batch_id = b.batch_id) AS collected_from,
                (SELECT MAX(pr.pickup_collected_time) FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id WHERE bs.batch_id = b.batch_id) AS collected_to,
                ' . batch_ffa_sql('Feedstock') . ' AS initial_ffa,
                ' . batch_ffa_sql('Biodiesel') . ' AS post_ffa
           FROM v_batch b LEFT JOIN batch_profile p ON p.batch_id = b.batch_id WHERE b.batch_code = ?'
    );
    $s->execute([$code]);
    $b = $s->fetch();
    if (!$b) {
        return null;
    }
    [$label, $tone] = BATCH_STATUS_UI[$b['clearance']] ?? ['Unknown', 'tag-pending'];

    $steps = ['esterification' => null, 'transesterification' => null];
    $q = $pdo->prepare('SELECT * FROM batch_step WHERE batch_id = ?');
    $q->execute([$b['batch_id']]);
    foreach ($q->fetchAll() as $r) {
        $steps[$r['step']] = [
            'catalyst'     => null, 'catalyst_g' => null, 'alcohol' => null, 'alcohol_l' => null,
            'ffa_after'    => dec_or_null($r['resulting_ffa']),
            'molar_ratio'  => dec_or_null($r['molar_ratio']),
            'temperature'  => dec_or_null($r['temperature_c']),
            'duration_min' => dec_or_null($r['time_min']),
            'agitation'    => dec_or_null($r['agitation_rpm']),
            'settling_h'   => dec_or_null($r['settling_h']),
        ];
    }
    $q = $pdo->prepare('SELECT br.step, br.amount, g.reagent_name, g.reagent_kind FROM batch_reagent br
                          JOIN reagent g ON g.reagent_id = br.reagent_id WHERE br.batch_id = ? ORDER BY g.reagent_id');
    $q->execute([$b['batch_id']]);
    foreach ($q->fetchAll() as $r) {
        if ($steps[$r['step']] !== null) {
            $steps[$r['step']][$r['reagent_kind']] = $r['reagent_name'];
            $steps[$r['step']][$r['reagent_kind'] === 'catalyst' ? 'catalyst_g' : 'alcohol_l'] = dec_or_null($r['amount']);
        }
    }

    return [
        'code'   => $b['batch_code'],
        'status' => ['stage' => (int) $b['stage'], 'clearance' => $b['clearance'], 'label' => $label, 'tone' => $tone],
        'general' => [
            'collected_from' => $b['collected_from'] === null ? null : substr($b['collected_from'], 0, 10),
            'collected_to'   => $b['collected_to'] === null ? null : substr($b['collected_to'], 0, 10),
            'converted'      => substr($b['created_at'], 0, 10),
        ],
        'feedstock' => [
            'sources'    => $b['sources'] === null ? [] : explode(',', $b['sources']),
            'starting_kg' => uco_kg($b['liters']),
            'initial_ffa' => dec_or_null($b['initial_ffa']),
            'appearance' => $b['appearance'],
        ],
        'esterification'       => $steps['esterification'],
        'transesterification'  => $steps['transesterification'],
        'output' => [
            'biodiesel_kg' => dec_or_null($b['biodiesel_kg']),
            'glycerol_kg'  => dec_or_null($b['glycerol_kg']),
            'post_ffa'    => dec_or_null($b['post_ffa']),
            'conversion'  => fame_conversion($b['biodiesel_kg'], $b['liters']),
        ],
    ];
}

/**
 * One page of the batch history, newest conversion first, plus the profile of the batch to show on the right.
 *   $q       part of a batch code; $days one of HISTORY_RANGES (by date converted); $source a bin code or ''; $stage a clearance (pending|on_hold|released|rejected) or ''
 *   $select  batch code to show in the detail panel (default: the first row of the page); with $page = 0 the list opens on its page
 * Returns [rows[], total, page, pages, per_page, sources[], profile].
 *   rows[]  code, source[], converted, starting_kg, ffa, biodiesel_kg, conversion, status[stage,label,tone]
 */
function batch_history(string $q, int $days, string $source, string $stage, int $page, string $select = ''): array
{
    if (!in_array($days, HISTORY_RANGES, true)) {
        $days = 30;
    }
    $pdo   = db();
    $where = [];
    $args  = [];
    if ($q !== '') {
        $where[] = 'b.batch_code LIKE ?';
        $args[]  = '%' . addcslashes($q, '%_\\') . '%';
    }
    if ($days > 0) {
        $where[] = 'b.created_at >= ?';
        $args[]  = date('Y-m-d 00:00:00', strtotime("-{$days} days"));
    }
    if ($source !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id JOIN bin bn ON bn.bin_id = pr.pickup_bin_id
                             WHERE bs.batch_id = b.batch_id AND bn.bin_code = ?)';
        $args[]  = $source;
    }
    if ($stage !== '' && isset(BATCH_STATUS_UI[$stage])) {
        $where[] = batch_clearance_sql() . ' = ?';
        $args[]  = $stage;
    }
    $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $s = $pdo->prepare("SELECT COUNT(*) FROM batch b {$filter}");
    $s->execute($args);
    $total = (int) $s->fetchColumn();
    if ($page <= 0 && $select !== '') {
        // Page 0 = "the page that holds $select" (the link from a testing record). Not in the filtered list: page 1.
        $pos = $pdo->prepare("SELECT COUNT(*) FROM batch b {$filter}" . ($where ? ' AND ' : ' WHERE ') . '(b.created_at, b.batch_id) > (SELECT x.created_at, x.batch_id FROM batch x WHERE x.batch_code = ?)'
            . ' AND EXISTS (SELECT 1 FROM batch y WHERE y.batch_code = ?)');
        $pos->execute([...$args, $select, $select]);
        $page = 1 + intdiv((int) $pos->fetchColumn(), HISTORY_PER_PAGE);
    }
    $pages = max(1, (int) ceil($total / HISTORY_PER_PAGE));
    $page  = min(max(1, $page), $pages);

    $s = $pdo->prepare(
        'SELECT b.batch_code, b.liters, b.stage, ' . batch_clearance_sql() . ' AS clearance, b.created_at, p.biodiesel_kg, ' . batch_sources_sql() . ' AS sources, ' . batch_ffa_sql('Feedstock') . " AS ffa
           FROM v_batch b LEFT JOIN batch_profile p ON p.batch_id = b.batch_id {$filter} ORDER BY b.created_at DESC, b.batch_id DESC LIMIT " . HISTORY_PER_PAGE . ' OFFSET ' . (($page - 1) * HISTORY_PER_PAGE)
    );
    $s->execute($args);
    $rows = array_map(function ($b) {
        [$label, $tone] = BATCH_STATUS_UI[$b['clearance']] ?? ['Unknown', 'tag-pending'];
        return [
            'code'        => $b['batch_code'],
            'source'      => $b['sources'] === null ? [] : explode(',', $b['sources']),
            'converted'   => substr($b['created_at'], 0, 10),
            'starting_kg' => uco_kg($b['liters']),
            'ffa'         => dec_or_null($b['ffa']),
            'biodiesel_kg' => dec_or_null($b['biodiesel_kg']),
            'conversion'  => fame_conversion($b['biodiesel_kg'], $b['liters']),
            'status'      => ['stage' => (int) $b['stage'], 'clearance' => $b['clearance'], 'label' => $label, 'tone' => $tone],
        ];
    }, $s->fetchAll());

    $profile = null;
    if ($select !== '') {
        $profile = batch_profile($select);   // may be on another page or outside the filters: still shown
    }
    if (!$profile && $rows) {
        $profile = batch_profile($rows[0]['code']);
    }

    return [
        'rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => HISTORY_PER_PAGE,
        'sources' => $pdo->query('SELECT DISTINCT bn.bin_code FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id
                                    JOIN bin bn ON bn.bin_id = pr.pickup_bin_id ORDER BY bn.bin_code')->fetchAll(PDO::FETCH_COLUMN),
        'profile' => $profile,
    ];
}

/** Every batch code, newest first: the picker on the Reports page. @return string[] */
function batch_codes(): array
{
    return db()->query('SELECT batch_code FROM batch ORDER BY created_at DESC, batch_id DESC LIMIT 500')->fetchAll(PDO::FETCH_COLUMN);
}

/**
 * The full report of one batch: its profile, its current test results (the latest record of each test, so a retest replaces
 * the failed attempt) and every remark made on any of its tests.
 *   $categories  list of TEST_CATEGORIES to show ([] = all);  $status 'pass'|'fail'|'';  $days 0 = all time
 *   $remarks     'with' | 'without' | '' (any)
 * Returns null for an unknown batch.
 */
function batch_report(string $code, array $categories, string $status, int $days, string $remarks, int $viewerId = 0): ?array
{
    $profile = batch_profile($code);
    if (!$profile) {
        return null;
    }
    $pdo = db();
    $s = $pdo->prepare('SELECT batch_id FROM batch WHERE batch_code = ?');
    $s->execute([$code]);
    $batchId = (int) $s->fetchColumn();

    $st = test_status_sql('t');
    $s = $pdo->prepare(
        "SELECT t.test_id, t.test_code, t.test_category, t.biodiesel_blend, t.test_parameter, t.test_method, t.test_standard,
                t.test_result, t.test_unit, t.test_limit, t.limit_unit, t.limit_type, t.created_at, {$st} AS status,
                (SELECT COUNT(*) FROM test_remark r WHERE r.test_id = t.test_id) AS remark_count
           FROM v_test_record t
          WHERE t.tested_batch_id = ?
            AND NOT EXISTS (SELECT 1 FROM v_test_record n WHERE n.tested_batch_id = t.tested_batch_id AND n.test_category = t.test_category
                              AND n.biodiesel_blend <=> t.biodiesel_blend AND n.test_parameter = t.test_parameter AND n.test_id > t.test_id)
          ORDER BY FIELD(t.test_category, 'Feedstock', 'Biodiesel', 'Engine', 'Emissions'), FIELD(t.biodiesel_blend, 'B5', 'B10', 'B20', 'B100'), t.test_parameter"
    );
    $s->execute([$batchId]);
    $all = array_map(fn ($t) => [
        'id' => (int) $t['test_id'], 'code' => $t['test_code'], 'category' => $t['test_category'], 'blend' => $t['biodiesel_blend'],
        'parameter' => $t['test_parameter'], 'method' => $t['test_method'], 'standard' => $t['test_standard'],
        'result' => trim_decimal($t['test_result']), 'unit' => $t['test_unit'], 'limit' => trim_decimal($t['test_limit']),
        'limit_unit' => $t['limit_unit'], 'limit_type' => $t['limit_type'], 'tested_at' => $t['created_at'],
        'status' => $t['status'], 'remarks' => (int) $t['remark_count'],
    ], $s->fetchAll());

    $counts = ['total' => count($all), 'passed' => 0, 'failed' => 0];
    foreach ($all as $t) {
        $counts[$t['status'] === 'pass' ? 'passed' : 'failed']++;
    }

    $categories = array_values(array_intersect($categories, TEST_CATEGORIES));
    $since = $days > 0 ? date('Y-m-d 00:00:00', strtotime("-{$days} days")) : null;
    $tests = array_values(array_filter($all, function ($t) use ($categories, $status, $since, $remarks) {
        return (!$categories || in_array($t['category'], $categories, true))
            && ($status === '' || $t['status'] === $status)
            && ($since === null || $t['tested_at'] >= $since)
            && ($remarks === '' || ($remarks === 'with' ? $t['remarks'] > 0 : $t['remarks'] === 0));
    }));

    $s = $pdo->prepare(
        'SELECT r.remark_id, r.test_id, r.author_id, r.body, r.created_at, u.access_level, t.test_parameter, t.test_code,
                COALESCE(CONCAT(ad.first_name, \' \', ad.last_name), CONCAT(op.first_name, \' \', op.last_name), CONCAT(am.first_name, \' \', am.last_name)) AS author
           FROM test_remark r
           JOIN v_test_record t ON t.test_id = r.test_id
           JOIN user_credentials u ON u.credential_id = r.author_id
           LEFT JOIN adviser_accounts  ad ON ad.credential_id = r.author_id
           LEFT JOIN operator_accounts op ON op.credential_id = r.author_id
           LEFT JOIN admin_accounts    am ON am.credential_id = r.author_id
          WHERE t.tested_batch_id = ? ORDER BY r.created_at, r.remark_id'
    );
    $s->execute([$batchId]);
    $thread = array_map(fn ($m) => [
        'id' => (int) $m['remark_id'], 'test_id' => (int) $m['test_id'], 'test' => $m['test_parameter'], 'test_code' => $m['test_code'],
        'author' => $m['author'] ?? 'Unknown', 'role' => $m['access_level'], 'mine' => $viewerId > 0 && (int) $m['author_id'] === $viewerId,
        'body' => $m['body'], 'at' => $m['created_at'],
    ], $s->fetchAll());

    return ['profile' => $profile, 'counts' => $counts, 'tests' => $tests, 'remarks' => $thread];
}
