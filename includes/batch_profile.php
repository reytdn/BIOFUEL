<?php
declare(strict_types=1);

/**
 * Batch profile, history and report (adviser Batch History and Reports pages).
 *
 * The "profile" of a batch is NOT a table: it is put together from what is already stored, so nothing is typed twice.
 *   General      date collected  = collected time of the batch's pickups (batch_source -> pickup_request)
 *                date converted  = batch.created_at
 *   Feedstock    source          = the bins of those pickups
 *                starting UCO    = batch.liters;  appearance = batch.feedstock_appearance
 *                initial FFA     = latest Feedstock 'Free fatty acid (FFA)' test_record
 *   Esterification, Transesterification = batch_process_step (the settings used)
 *   Output       biodiesel / glycerol yield = batch columns; post-lab FFA = latest Biodiesel 'Free fatty acid (FFA)' test_record;
 *                FAME conversion = biodiesel_liters / liters (worked out, never stored)
 * Tables: database/portal.sql. Pass or fail comes from test_status_sql() (includes/testing.php).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/testing.php';

/** The test_record parameter the profile reads its two FFA figures from. Becomes configuration with the admin's Testing Records module. */
const PROFILE_FFA_PARAMETER = 'Free fatty acid (FFA)';

const HISTORY_PER_PAGE = 9;
const HISTORY_RANGES   = [7, 30, 90, 365, 0];   // days back (by date converted); 0 = all time

/** batch.stage => [label shown, pill class]. 0 Intake, 1 Processing, 2 Release (see batch_stage). */
const BATCH_STAGE_UI = [0 => ['Intake', 'tag-pending'], 1 => ['Processing', 'tag-hold'], 2 => ['Released', 'tag-ok']];

/** '56.40' -> '56.4', null stays null */
function dec_or_null(mixed $v): ?string
{
    return $v === null ? null : trim_decimal((string) $v);
}

/** FAME conversion in percent (biodiesel yield over starting UCO), or null until a yield is recorded. */
function fame_conversion(mixed $biodiesel, mixed $liters): ?string
{
    if ($biodiesel === null || (float) $liters <= 0) {
        return null;
    }
    return trim_decimal(number_format(100 * (float) $biodiesel / (float) $liters, 1, '.', ''));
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
    $cat = $category === 'Biodiesel' ? 'Biodiesel' : 'Feedstock';
    $par = db()->quote(PROFILE_FFA_PARAMETER);
    return "(SELECT t.test_result FROM test_record t WHERE t.tested_batch_id = {$b}.batch_id AND t.test_category = '{$cat}' AND t.test_parameter = {$par}
              ORDER BY t.created_at DESC, t.test_id DESC LIMIT 1)";
}

/**
 * The full profile of one batch (null if there is no such batch).
 *   code, status [stage, label, tone],
 *   general      [collected_from, collected_to (Y-m-d or null), converted (Y-m-d)]
 *   feedstock    [sources[], starting_l, initial_ffa, appearance]
 *   esterification, transesterification   null when that step was not done, else the step's settings
 *   output       [biodiesel_l, glycerol_l, post_ffa, conversion]       (null = not recorded yet)
 */
function batch_profile(string $code): ?array
{
    $pdo = db();
    $s = $pdo->prepare(
        'SELECT b.batch_id, b.batch_code, b.liters, b.stage, b.created_at, b.feedstock_appearance, b.biodiesel_liters, b.glycerol_liters,
                ' . batch_sources_sql() . ' AS sources,
                (SELECT MIN(pr.pickup_collected_time) FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id WHERE bs.batch_id = b.batch_id) AS collected_from,
                (SELECT MAX(pr.pickup_collected_time) FROM batch_source bs JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id WHERE bs.batch_id = b.batch_id) AS collected_to,
                ' . batch_ffa_sql('Feedstock') . ' AS initial_ffa,
                ' . batch_ffa_sql('Biodiesel') . ' AS post_ffa
           FROM batch b WHERE b.batch_code = ?'
    );
    $s->execute([$code]);
    $b = $s->fetch();
    if (!$b) {
        return null;
    }
    [$label, $tone] = BATCH_STAGE_UI[(int) $b['stage']] ?? ['Unknown', 'tag-pending'];

    $steps = ['esterification' => null, 'transesterification' => null];
    $q = $pdo->prepare('SELECT * FROM batch_process_step WHERE batch_id = ?');
    $q->execute([$b['batch_id']]);
    foreach ($q->fetchAll() as $r) {
        $steps[$r['step']] = [
            'catalyst'     => $r['catalyst'],
            'catalyst_g'   => dec_or_null($r['catalyst_g']),
            'alcohol'      => $r['alcohol'],
            'alcohol_l'    => dec_or_null($r['alcohol_l']),
            'ffa_after'    => dec_or_null($r['ffa_after']),
            'molar_ratio'  => dec_or_null($r['molar_ratio']),
            'temperature'  => dec_or_null($r['temperature_c']),
            'duration_min' => $r['duration_min'] === null ? null : (int) $r['duration_min'],
            'agitation'    => $r['agitation_rpm'] === null ? null : (int) $r['agitation_rpm'],
            'settling_h'   => dec_or_null($r['settling_h']),
        ];
    }

    return [
        'code'   => $b['batch_code'],
        'status' => ['stage' => (int) $b['stage'], 'label' => $label, 'tone' => $tone],
        'general' => [
            'collected_from' => $b['collected_from'] === null ? null : substr($b['collected_from'], 0, 10),
            'collected_to'   => $b['collected_to'] === null ? null : substr($b['collected_to'], 0, 10),
            'converted'      => substr($b['created_at'], 0, 10),
        ],
        'feedstock' => [
            'sources'    => $b['sources'] === null ? [] : explode(',', $b['sources']),
            'starting_l' => trim_decimal((string) $b['liters']),
            'initial_ffa' => dec_or_null($b['initial_ffa']),
            'appearance' => $b['feedstock_appearance'],
        ],
        'esterification'       => $steps['esterification'],
        'transesterification'  => $steps['transesterification'],
        'output' => [
            'biodiesel_l' => dec_or_null($b['biodiesel_liters']),
            'glycerol_l'  => dec_or_null($b['glycerol_liters']),
            'post_ffa'    => dec_or_null($b['post_ffa']),
            'conversion'  => fame_conversion($b['biodiesel_liters'], $b['liters']),
        ],
    ];
}

/**
 * One page of the batch history, newest conversion first, plus the profile of the batch to show on the right.
 *   $q       part of a batch code; $days one of HISTORY_RANGES (by date converted); $source a bin code or ''; $stage '0'|'1'|'2' or ''
 *   $select  batch code to show in the detail panel (default: the first row of the page); with $page = 0 the list opens on its page
 * Returns [rows[], total, page, pages, per_page, sources[], profile].
 *   rows[]  code, source[], converted, starting_l, ffa, biodiesel_l, conversion, status[stage,label,tone]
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
    if ($stage !== '' && isset(BATCH_STAGE_UI[(int) $stage]) && ctype_digit($stage)) {
        $where[] = 'b.stage = ?';
        $args[]  = (int) $stage;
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
        'SELECT b.batch_code, b.liters, b.stage, b.created_at, b.biodiesel_liters, ' . batch_sources_sql() . ' AS sources, ' . batch_ffa_sql('Feedstock') . " AS ffa
           FROM batch b {$filter} ORDER BY b.created_at DESC, b.batch_id DESC LIMIT " . HISTORY_PER_PAGE . ' OFFSET ' . (($page - 1) * HISTORY_PER_PAGE)
    );
    $s->execute($args);
    $rows = array_map(function ($b) {
        [$label, $tone] = BATCH_STAGE_UI[(int) $b['stage']] ?? ['Unknown', 'tag-pending'];
        return [
            'code'        => $b['batch_code'],
            'source'      => $b['sources'] === null ? [] : explode(',', $b['sources']),
            'converted'   => substr($b['created_at'], 0, 10),
            'starting_l'  => trim_decimal((string) $b['liters']),
            'ffa'         => dec_or_null($b['ffa']),
            'biodiesel_l' => dec_or_null($b['biodiesel_liters']),
            'conversion'  => fame_conversion($b['biodiesel_liters'], $b['liters']),
            'status'      => ['stage' => (int) $b['stage'], 'label' => $label, 'tone' => $tone],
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
           FROM test_record t
          WHERE t.tested_batch_id = ?
            AND NOT EXISTS (SELECT 1 FROM test_record n WHERE n.tested_batch_id = t.tested_batch_id AND n.test_category = t.test_category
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
           JOIN test_record t ON t.test_id = r.test_id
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

/* ---------- Recording the process (for the operator pages to call; the adviser pages only read) ---------- */

/** A number in range or an ApiError. */
function process_number(array $in, string $key, string $label, float $min, float $max, bool $required = true): ?float
{
    $v = $in[$key] ?? '';
    if ($v === '' || $v === null) {
        if ($required) {
            throw new ApiError("Enter {$label}.", 422);
        }
        return null;
    }
    if (!is_numeric($v) || (float) $v < $min || (float) $v > $max) {
        throw new ApiError(ucfirst($label) . " must be a number from {$min} to {$max}.", 422);
    }
    return (float) $v;
}

/**
 * Records (or corrects) one reaction step of a batch. $step is 'esterification' or 'transesterification'.
 * $in: catalyst, catalyst_g, alcohol, alcohol_l; esterification adds ffa_after (optional);
 * transesterification adds molar_ratio, temperature, duration_min, agitation, settling_h (all required).
 */
function save_process_step(int $userId, string $batchCode, string $step, array $in): string
{
    if ($step !== 'esterification' && $step !== 'transesterification') {
        throw new ApiError('Choose esterification or transesterification.', 422);
    }
    $text = function (string $k, string $label) use ($in): string {
        $v = trim((string) ($in[$k] ?? ''));
        if ($v === '' || mb_strlen($v) > 40) {
            throw new ApiError("Enter {$label} (up to 40 characters).", 422);
        }
        return $v;
    };
    $catalyst = $text('catalyst', 'the catalyst');
    $alcohol  = $text('alcohol', 'the alcohol');
    $catG     = process_number($in, 'catalyst_g', 'the catalyst amount in grams', 0, 100000);
    $alcL     = process_number($in, 'alcohol_l', 'the alcohol amount in litres', 0, 100000);
    $ester    = $step === 'esterification';
    $ffa      = $ester ? process_number($in, 'ffa_after', 'the FFA after esterification', 0, 100, false) : null;
    $ratio    = $ester ? null : process_number($in, 'molar_ratio', 'the molar ratio', 0.1, 100);
    $temp     = $ester ? null : process_number($in, 'temperature', 'the temperature in °C', 0, 200);
    $mins     = $ester ? null : process_number($in, 'duration_min', 'the reaction time in minutes', 1, 10000);
    $rpm      = $ester ? null : process_number($in, 'agitation', 'the agitation in RPM', 0, 10000);
    $settle   = $ester ? null : process_number($in, 'settling_h', 'the settling time in hours', 0, 999);

    return in_transaction(function (PDO $pdo) use ($userId, $batchCode, $step, $catalyst, $alcohol, $catG, $alcL, $ffa, $ratio, $temp, $mins, $rpm, $settle) {
        $s = $pdo->prepare('SELECT batch_id FROM batch WHERE batch_code = ? FOR UPDATE');
        $s->execute([$batchCode]);
        $id = $s->fetchColumn();
        if ($id === false) {
            throw new ApiError('Choose a batch.', 422);
        }
        $pdo->prepare(
            'INSERT INTO batch_process_step (batch_id, step, catalyst, catalyst_g, alcohol, alcohol_l, ffa_after, molar_ratio, temperature_c, duration_min,
                                             agitation_rpm, settling_h, recorded_by, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE catalyst = VALUES(catalyst), catalyst_g = VALUES(catalyst_g), alcohol = VALUES(alcohol), alcohol_l = VALUES(alcohol_l),
               ffa_after = VALUES(ffa_after), molar_ratio = VALUES(molar_ratio), temperature_c = VALUES(temperature_c), duration_min = VALUES(duration_min),
               agitation_rpm = VALUES(agitation_rpm), settling_h = VALUES(settling_h), recorded_by = VALUES(recorded_by), recorded_at = VALUES(recorded_at)'
        )->execute([(int) $id, $step, $catalyst, $catG, $alcohol, $alcL, $ffa, $ratio, $temp, $mins, $rpm, $settle, $userId, date('Y-m-d H:i:s')]);
        return ucfirst($step) . ' saved for ' . $batchCode . '.';
    });
}

/** Records the batch's appearance and/or yields. Keys (all optional, '' clears): appearance, biodiesel_l, glycerol_l. */
function save_batch_output(string $batchCode, array $in): string
{
    $appearance = trim((string) ($in['appearance'] ?? ''));
    if (mb_strlen($appearance) > 40) {
        throw new ApiError('Appearance can be up to 40 characters.', 422);
    }
    $bio = process_number($in, 'biodiesel_l', 'the biodiesel yield in litres', 0, 100000, false);
    $gly = process_number($in, 'glycerol_l', 'the glycerol yield in litres', 0, 100000, false);
    $s = db()->prepare('UPDATE batch SET feedstock_appearance = ?, biodiesel_liters = ?, glycerol_liters = ?, updated_at = ? WHERE batch_code = ?');
    $s->execute([$appearance === '' ? null : $appearance, $bio, $gly, date('Y-m-d H:i:s'), $batchCode]);
    $chk = db()->prepare('SELECT COUNT(*) FROM batch WHERE batch_code = ?');
    $chk->execute([$batchCode]);
    if (!(int) $chk->fetchColumn()) {
        throw new ApiError('Choose a batch.', 422);
    }
    return 'Batch details saved for ' . $batchCode . '.';
}
