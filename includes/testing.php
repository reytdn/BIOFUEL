<?php
declare(strict_types=1);

/**
 * Testing records: the list the adviser's Testing Records page shows (api/adviser/testing_records.php).
 * Tables: test_record, test_remark, batch, batch_source (database/portal.sql). Operators and admins record the tests,
 * advisers read them and leave remarks (comments).
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/codes.php';

const TEST_CATEGORIES = ['Feedstock', 'Biodiesel', 'Engine', 'Emissions'];
const TEST_RANGES     = [7, 30, 90, 365, 0];   // days back; 0 = all time
const TEST_PER_PAGE   = 9;
const REMARK_MAX      = 1000;   // characters, the size of test_remark.body

/** How many tests are marked Required in Testing Records > Configuration (what a batch's "tests done" is counted against). */
function batch_required_tests(): int
{
    return (int) db()->query('SELECT COUNT(*) FROM test_parameter WHERE is_required = 1')->fetchColumn();
}

/** The id of a named standard, parameter or tester, adding it the first time it is used. */
function lookup_id(PDO $pdo, string $table, array $cols): int
{
    $ids = ['test_standard' => 'standard_id', 'test_parameter' => 'parameter_id', 'lab_tester' => 'tester_id'];
    $id = $ids[$table];
    // Column names come from the callers in this project, never from a request.
    $pdo->prepare("INSERT INTO $table (" . implode(', ', array_keys($cols)) . ') VALUES (' . implode(', ', array_fill(0, count($cols), '?')) . ")
                   ON DUPLICATE KEY UPDATE $id = LAST_INSERT_ID($id)")->execute(array_values($cols));
    return (int) $pdo->lastInsertId();
}

/** batch.stage of a released batch (0 Intake, 1 Processing, 2 Release). */
const BATCH_RELEASE_STAGE = 2;



/**
 * SQL that tells whether a record passed: 'pass' or 'fail'. Nothing is stored, it is always worked out from the
 * result, the limit and its direction ('max' must not exceed it, 'min' must reach it), so it can never go stale.
 * The same expression is what the dashboard's pass counts and passing rates should use.
 */
function test_status_sql(string $t = 't'): string
{
    return "CASE WHEN ({$t}.limit_type = 'max' AND {$t}.test_result <= {$t}.test_limit)
                   OR ({$t}.limit_type = 'min' AND {$t}.test_result >= {$t}.test_limit)
                 THEN 'pass' ELSE 'fail' END";
}

/** '1.9000' -> '1.9', '112.0000' -> '112' */
function trim_decimal(string $v): string
{
    return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
}

/**
 * One page of testing records, newest first.
 *   $q         part of a batch code ('0007', 'UCO-26-0007'); '' = any
 *   $days      one of TEST_RANGES (0 = all time)
 *   $category  one of TEST_CATEGORIES, or '' for all
 *   $status    'pass', 'fail' or '' for all
 *   $viewerId  the signed-in account, so its own remarks can be marked as 'mine'
 * Returns ['records' => [...], 'total' => n, 'page' => n, 'pages' => n, 'per_page' => n].
 */
function testing_records(string $q, int $days, string $category, string $status, int $page, int $viewerId = 0): array
{
    if (!in_array($days, TEST_RANGES, true)) {
        $days = 30;
    }
    if (!in_array($category, TEST_CATEGORIES, true)) {
        $category = '';
    }
    if ($status !== 'pass' && $status !== 'fail') {
        $status = '';
    }

    $where  = [];
    $params = [];
    if ($q !== '') {
        $where[]  = 'b.batch_code LIKE ?';
        $params[] = '%' . addcslashes($q, '%_\\') . '%';
    }
    if ($days > 0) {
        $where[]  = 't.created_at >= ?';
        $params[] = date('Y-m-d H:i:s', strtotime("-{$days} days"));
    }
    if ($category !== '') {
        $where[]  = 't.test_category = ?';
        $params[] = $category;
    }
    if ($status !== '') {
        $where[]  = '(' . test_status_sql() . ') = ?';
        $params[] = $status;
    }
    $filter = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $pdo = db();
    $s = $pdo->prepare("SELECT COUNT(*) FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id {$filter}");
    $s->execute($params);
    $total = (int) $s->fetchColumn();
    $pages = max(1, (int) ceil($total / TEST_PER_PAGE));
    $page  = min(max(1, $page), $pages);

    $s = $pdo->prepare(
        'SELECT t.test_id, t.test_code, b.batch_code, t.test_category, t.biodiesel_blend, t.test_parameter,
                t.test_result, t.test_unit, t.test_limit, t.limit_unit, t.limit_type, t.test_method, t.test_standard,
                t.attached_file, t.created_at, t.updated_at,
                ' . test_status_sql() . ' AS status,
                (SELECT GROUP_CONCAT(DISTINCT bn.bin_code ORDER BY bn.bin_code SEPARATOR \',\')
                   FROM batch_source bs
                   JOIN pickup_request pr ON pr.pickup_id = bs.pickup_id
                   JOIN bin bn ON bn.bin_id = pr.pickup_bin_id
                  WHERE bs.batch_id = t.tested_batch_id) AS source_bins,
                COALESCE(lt.tester_name, u.full_name) AS tested_by
           FROM v_test_record t
           JOIN batch b ON b.batch_id = t.tested_batch_id
           LEFT JOIN lab_tester lt ON lt.tester_id = t.tester_id
           LEFT JOIN v_user_name u ON u.credential_id = t.created_by
          ' . $filter . '
          ORDER BY t.created_at DESC, t.test_id DESC
          LIMIT ' . TEST_PER_PAGE . ' OFFSET ' . (($page - 1) * TEST_PER_PAGE)
    );
    $s->execute($params);

    $records = array_map(fn ($r) => [
        'id'          => (int) $r['test_id'],
        'code'        => $r['test_code'],
        'batch'       => $r['batch_code'],
        'category'    => $r['test_category'],
        'blend'       => $r['biodiesel_blend'],
        'parameter'   => $r['test_parameter'],
        'result'      => trim_decimal($r['test_result']),
        'unit'        => $r['test_unit'],
        'limit'       => trim_decimal($r['test_limit']),
        'limit_unit'  => $r['limit_unit'],
        'limit_type'  => $r['limit_type'],
        'method'      => $r['test_method'],
        'standard'    => $r['test_standard'],
        'file'        => $r['attached_file'],
        'remarks'     => [],   // filled below
        'status'      => $r['status'],
        'source_bins' => $r['source_bins'] === null ? [] : explode(',', $r['source_bins']),   // derived: the bins of the batch's pickups
        'tested_by'   => $r['tested_by'],
        'tested_at'   => $r['created_at'],
        'version'     => $r['updated_at'],
    ], $s->fetchAll());

    // Remarks of the records on this page, oldest first (one query for all of them).
    if ($records) {
        $ids  = array_column($records, 'id');
        $s = $pdo->prepare(
            'SELECT r.remark_id, r.test_id, r.author_id, r.body, r.created_at, u.access_level,
                    COALESCE(CONCAT(ad.first_name, \' \', ad.last_name), CONCAT(op.first_name, \' \', op.last_name), CONCAT(am.first_name, \' \', am.last_name)) AS author
               FROM test_remark r
               JOIN user_credentials u ON u.credential_id = r.author_id
               LEFT JOIN adviser_accounts  ad ON ad.credential_id = r.author_id
               LEFT JOIN operator_accounts op ON op.credential_id = r.author_id
               LEFT JOIN admin_accounts    am ON am.credential_id = r.author_id
              WHERE r.test_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
              ORDER BY r.created_at, r.remark_id'
        );
        $s->execute($ids);
        $byTest = [];
        foreach ($s->fetchAll() as $m) {
            $byTest[(int) $m['test_id']][] = [
                'id'     => (int) $m['remark_id'],
                'author' => $m['author'] ?? 'Unknown',
                'role'   => $m['access_level'],
                'mine'   => $viewerId > 0 && (int) $m['author_id'] === $viewerId,
                'body'   => $m['body'],
                'at'     => $m['created_at'],
            ];
        }
        foreach ($records as &$rec) {
            $rec['remarks'] = $byTest[$rec['id']] ?? [];
        }
        unset($rec);
    }

    return ['records' => $records, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => TEST_PER_PAGE];
}

/** Adds a remark (comment) to a test record. Anyone with an account may be the author; the page decides who can call this. */
function add_test_remark(int $testId, int $authorId, string $body): string
{
    $body = trim($body);
    if ($body === '') {
        throw new ApiError('Write a remark first.', 422);
    }
    if (mb_strlen($body) > REMARK_MAX) {
        throw new ApiError('A remark can be up to ' . REMARK_MAX . ' characters.', 422);
    }
    $pdo = db();
    $s = $pdo->prepare('SELECT test_code FROM test_record WHERE test_id = ?');
    $s->execute([$testId]);
    $code = $s->fetchColumn();
    if ($code === false) {
        throw new ApiError('That test record no longer exists.', 404);
    }
    $pdo->prepare('INSERT INTO test_remark (test_id, author_id, body, created_at) VALUES (?, ?, ?, ?)')
        ->execute([$testId, $authorId, $body, date('Y-m-d H:i:s')]);
    return 'Remark added to ' . $code . '.';
}

/** Limit direction of a test: 'max' (the result must not exceed the limit) or 'min' (must reach it). */
const TEST_LIMIT_TYPES = ['max' => 'At most', 'min' => 'At least'];
const TEST_BLENDS      = ['B5', 'B10', 'B20', 'B100'];

/**
 * Records one lab result on a batch (an operator or an admin). $in keys: batch_code, category, blend, parameter, result,
 * unit, limit, limit_unit, limit_type, method, standard; optional date, tested_by, remarks. Returns ['code' => 'TR-26-00015', 'batch' => 'UCO-26-0003',
 * 'status' => 'pass'|'fail', 'parameter' => ..., 'result' => '1.45 %'].
 */
function create_test_record(int $userId, array $in): array
{
    $text = function (string $key, string $label, int $max, bool $required = true) use ($in): ?string {
        $v = trim((string) ($in[$key] ?? ''));
        if ($v === '') {
            if ($required) {
                throw new ApiError("Enter {$label}.", 422);
            }
            return null;
        }
        if (mb_strlen($v) > $max) {
            throw new ApiError(ucfirst($label) . " can be up to {$max} characters.", 422);
        }
        return $v;
    };
    $num = function (string $key, string $label) use ($in): float {
        $v = $in[$key] ?? '';
        if (!is_numeric($v) || abs((float) $v) >= 1e7) {
            throw new ApiError("Enter {$label} as a number.", 422);
        }
        return round((float) $v, 4);
    };

    $category = (string) ($in['category'] ?? '');
    if (!in_array($category, TEST_CATEGORIES, true)) {
        throw new ApiError('Choose a test category.', 422);
    }
    $blend = (string) ($in['blend'] ?? '');
    if ($blend === '' || $category === 'Feedstock') {
        $blend = null;
    } elseif (!in_array($blend, TEST_BLENDS, true)) {
        throw new ApiError('Choose a blend.', 422);
    }
    $limitType = (string) ($in['limit_type'] ?? '');
    if (!isset(TEST_LIMIT_TYPES[$limitType])) {
        throw new ApiError('Choose whether the limit is a maximum or a minimum.', 422);
    }
    $parameter = $text('parameter', 'the parameter', 80);
    $unit      = $text('unit', 'the unit', 20);
    $limitUnit = $text('limit_unit', 'the limit unit', 20, false) ?? $unit;
    $method    = $text('method', 'the test method', 80);
    $standard  = $text('standard', 'the test standard', 40);
    $result    = $num('result', 'the result');
    $limit     = $num('limit', 'the limit');

    $tester  = $text('tested_by', 'the tester', 80, false);
    $remarks = $text('remarks', 'the remarks', REMARK_MAX, false);
    $day     = trim((string) ($in['date'] ?? ''));
    $at      = $day === '' ? date('Y-m-d H:i:s') : test_date($day) . date(' H:i:s');

    return in_transaction(function (PDO $pdo) use ($userId, $in, $category, $blend, $limitType, $parameter, $unit, $limitUnit, $method, $standard, $result, $limit, $tester, $remarks, $at) {
        $s = $pdo->prepare('SELECT batch_id, batch_code FROM batch WHERE batch_code = ?');
        $s->execute([trim((string) ($in['batch_code'] ?? ''))]);
        $batch = $s->fetch();
        if (!$batch) {
            throw new ApiError('Choose a batch.', 422);
        }
        $code = sequence_code($pdo, 'TR', 5);
        $now  = date('Y-m-d H:i:s');
        $pdo->prepare(
            'INSERT INTO test_record (test_code, tested_batch_id, parameter_id, standard_id, biodiesel_blend, test_result, test_unit,
                                      test_limit, limit_unit, limit_type, test_method, tester_id, created_by, created_at, updated_at, recorded_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([$code, (int) $batch['batch_id'], lookup_id($pdo, 'test_parameter', ['category' => $category, 'parameter_name' => $parameter]),
                    lookup_id($pdo, 'test_standard', ['standard_name' => $standard]), $blend, $result, $unit, $limit, $limitUnit, $limitType, $method,
                    $tester === null ? null : lookup_id($pdo, 'lab_tester', ['tester_name' => $tester]), $userId, $at, $now, $now]);
        $testId = (int) $pdo->lastInsertId();
        if ($remarks !== null) {
            add_test_remark($testId, $userId, $remarks);
        }
        $pass = $limitType === 'max' ? $result <= $limit : $result >= $limit;
        return [
            'id' => $testId, 'code' => $code, 'batch' => $batch['batch_code'], 'status' => $pass ? 'pass' : 'fail', 'parameter' => $parameter,
            'result' => trim_decimal(number_format($result, 4, '.', '')) . ($unit ? ' ' . $unit : ''),
        ];
    });
}

/** A test or conversion date 'YYYY-MM-DD' that is real and not in the future. */
function test_date(string $v): string
{
    $d = DateTime::createFromFormat('!Y-m-d', $v);
    if (!$d || $d->format('Y-m-d') !== $v || $v > date('Y-m-d')) {
        throw new ApiError('Choose a date that is not in the future.', 422);
    }
    return $v;
}

/** The latest result of every test (same batch, category, blend and parameter) that currently fails, newest first. */
function failing_tests(int $limit = 50): array
{
    $status = test_status_sql('t');
    return db()->query(
        "SELECT t.test_code, t.test_parameter, t.created_at, b.batch_code
           FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id
          WHERE $status = 'fail'
            AND NOT EXISTS (SELECT 1 FROM v_test_record n WHERE n.tested_batch_id = t.tested_batch_id AND n.test_category = t.test_category
                              AND n.biodiesel_blend <=> t.biodiesel_blend AND n.test_parameter = t.test_parameter AND n.test_id > t.test_id)
          ORDER BY t.created_at DESC, t.test_id DESC LIMIT " . (int) $limit
    )->fetchAll();
}
