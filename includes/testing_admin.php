<?php
declare(strict_types=1);

/**
 * Admin Testing Records: record edits, Batches, Configuration and the Activity Log.
 * Needs database/migrate_admin_testing.sql. Every write runs in a transaction and leaves a row in audit_log.
 */

require_once __DIR__ . '/operator.php';   // create_batch(), release_batch(), log_batch_stage(); loads testing.php

const CLEARANCE   = ['pending' => 'Pending', 'on_hold' => 'On Hold', 'released' => 'Released', 'rejected' => 'Rejected'];
const BATCH_STEPS = ['e' => 'esterification', 't' => 'transesterification'];
/** Batch form step field => [column, label, highest value] */
const STEP_FIELDS = [
    'temp'  => ['temperature_c', 'Temperature (°C)', 999], 'time' => ['time_min', 'Time (min)', 100000], 'ratio' => ['molar_ratio', 'Molar ratio', 999],
    'agit'  => ['agitation_rpm', 'Agitation (RPM)', 100000], 'settle' => ['settling_h', 'Settling (h)', 10000], 'ffa' => ['resulting_ffa', 'Resulting FFA (%)', 100],
];

/* ---------- Shared helpers ---------- */

function row_of(string $sql, array $args = []): ?array
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s->fetch() ?: null;
}

function rows_of(string $sql, array $args = [], int $mode = PDO::FETCH_ASSOC): array
{
    $s = db()->prepare($sql);
    $s->execute($args);
    return $s->fetchAll($mode);
}

/** One page of a query: ['rows' => [...], 'total', 'page', 'pages', 'per_page']. */
function paged(string $select, string $from, array $args, string $order, int $page): array
{
    $total = (int) row_of("SELECT COUNT(*) AS n $from", $args)['n'];
    $pages = max(1, (int) ceil($total / TEST_PER_PAGE));
    $page  = min(max(1, $page), $pages);
    $rows  = rows_of("$select $from ORDER BY $order LIMIT " . TEST_PER_PAGE . ' OFFSET ' . (($page - 1) * TEST_PER_PAGE), $args);
    return ['rows' => $rows, 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => TEST_PER_PAGE];
}

function since(int $days): ?string
{
    return in_array($days, TEST_RANGES, true) && $days > 0 ? date('Y-m-d H:i:s', strtotime("-{$days} days")) : null;
}

function like(string $q): string
{
    return '%' . addcslashes($q, '%_\\') . '%';
}

function need_reason(array $in): string
{
    $reason = trim((string) ($in['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 255) {
        throw new ApiError('Give a reason for this change (up to 255 characters).', 422);
    }
    return $reason;
}

/** '' => null, otherwise a number from 0 to $max. */
function opt_number(mixed $v, string $label, float $max): ?float
{
    $v = trim((string) $v);
    if ($v === '') {
        return null;
    }
    if (!is_numeric($v) || (float) $v < 0 || (float) $v > $max) {
        throw new ApiError("$label must be a number from 0 to $max.", 422);
    }
    return round((float) $v, 2);
}

function need_text(array $in, string $key, string $label, int $max): string
{
    $v = trim((string) ($in[$key] ?? ''));
    if ($v === '' || mb_strlen($v) > $max) {
        throw new ApiError("Enter $label (up to $max characters).", 422);
    }
    return $v;
}

function check_version(string $current, array $in): void
{
    if (($in['version'] ?? '') !== $current) {
        throw new ApiError('Someone else changed this while you had it open. Reload it and try again.', 409);
    }
}

function audit(int $userId, string $area, int $refId, string $code, string $action, string $reason, array $before, array $after): void
{
    db()->prepare('INSERT INTO audit_log (area, ref_id, ref_code, action, reason, snapshot, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
        ->execute([$area, $refId, $code, $action, $reason, json_encode(['before' => $before, 'after' => $after], JSON_UNESCAPED_UNICODE), $userId, date('Y-m-d H:i:s')]);
}

/** The fields that differ between the two halves of a snapshot. */
function snapshot_changes(string $json): array
{
    $s = json_decode($json, true) ?: [];
    $out = [];
    foreach (array_keys(($s['before'] ?? []) + ($s['after'] ?? [])) as $k) {
        $from = (string) ($s['before'][$k] ?? '');
        $to   = (string) ($s['after'][$k] ?? '');
        if ($from !== $to) {
            $out[] = ['field' => $k, 'from' => $from, 'to' => $to];
        }
    }
    return $out;
}

function entity_history(string $area, int $refId, string $code = ''): array
{
    $args = [$area, $refId];
    $extra = '';
    if ($code !== '') {   // configuration rows are identified by standard + parameter
        $extra  = ' AND l.ref_code = ?';
        $args[] = $code;
    }
    return array_map(fn ($r) => [
        'at' => $r['changed_at'], 'by' => $r['full_name'], 'action' => $r['action'], 'reason' => $r['reason'], 'changes' => snapshot_changes($r['snapshot']),
    ], rows_of("SELECT l.*, u.full_name FROM audit_log l JOIN v_user_name u ON u.credential_id = l.changed_by
                 WHERE l.area = ? AND l.ref_id = ?$extra ORDER BY l.log_id DESC", $args));
}

/* ---------- Test records ---------- */

function record_values(array $r): array
{
    return [
        'Batch' => $r['batch_code'], 'Date' => substr($r['created_at'], 0, 10), 'Parameter' => $r['test_parameter'],
        'Result' => trim_decimal($r['test_result']) . ' ' . $r['test_unit'],
        'Limit' => ($r['limit_type'] === 'min' ? '≥ ' : '≤ ') . trim_decimal($r['test_limit']) . ' ' . $r['limit_unit'],
        'Method' => $r['test_method'], 'Standard' => $r['test_standard'],
    ];
}

function find_record(int $id, bool $lock = false): array
{
    if ($lock) {
        row_of('SELECT test_id FROM test_record WHERE test_id = ? FOR UPDATE', [$id]);
    }
    $r = row_of('SELECT t.*, b.batch_code FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id WHERE t.test_id = ?', [$id]);
    if (!$r) {
        throw new ApiError('That test record no longer exists.', 404);
    }
    return $r;
}

function update_record(int $userId, array $in): string
{
    $reason    = need_reason($in);
    $parameter = need_text($in, 'parameter', 'the parameter', 80);
    $unit      = need_text($in, 'unit', 'the unit', 20);
    $limitUnit = need_text($in, 'limit_unit', 'the limit unit', 20);
    $method    = need_text($in, 'method', 'the method', 80);
    $standard  = need_text($in, 'standard', 'the standard', 40);
    $day       = test_date((string) ($in['date'] ?? ''));
    $limitType = (string) ($in['limit_type'] ?? '');
    if (!isset(TEST_LIMIT_TYPES[$limitType])) {
        throw new ApiError('Choose ≤ or ≥ for the limit.', 422);
    }
    foreach (['result', 'limit'] as $k) {
        if (!is_numeric($in[$k] ?? '') || abs((float) $in[$k]) >= 1e7) {
            throw new ApiError('Result and limit must be numbers.', 422);
        }
    }
    return in_transaction(function (PDO $pdo) use ($userId, $in, $reason, $parameter, $unit, $limitUnit, $method, $standard, $day, $limitType) {
        $old = find_record((int) ($in['id'] ?? 0), true);
        check_version($old['updated_at'], $in);
        $batch = row_of('SELECT batch_id FROM batch WHERE batch_code = ?', [(string) ($in['batch_code'] ?? '')]);
        if (!$batch) {
            throw new ApiError('Choose a batch.', 422);
        }
        $pdo->prepare('UPDATE test_record SET tested_batch_id = ?, parameter_id = ?, standard_id = ?, test_result = ?, test_unit = ?, test_limit = ?,
                              limit_unit = ?, limit_type = ?, test_method = ?, created_at = ?, updated_at = ? WHERE test_id = ?')
            ->execute([$batch['batch_id'], lookup_id($pdo, 'test_parameter', ['category' => $old['test_category'], 'parameter_name' => $parameter]),
                       lookup_id($pdo, 'test_standard', ['standard_name' => $standard]), round((float) $in['result'], 4), $unit,
                       round((float) $in['limit'], 4), $limitUnit, $limitType, $method, $day . substr($old['created_at'], 10), date('Y-m-d H:i:s'), $old['test_id']]);
        $before = record_values($old);
        $after  = record_values(find_record((int) $old['test_id']));
        if ($before === $after) {
            throw new ApiError('Nothing was changed.', 422);
        }
        audit($userId, 'record', (int) $old['test_id'], $old['test_code'], 'edit', $reason, $before, $after);
        return $old['test_code'] . ' saved as a new version.';
    });
}

function delete_record(int $userId, array $in): string
{
    $reason = need_reason($in);
    return in_transaction(function (PDO $pdo) use ($userId, $in, $reason) {
        $old = find_record((int) ($in['id'] ?? 0), true);
        audit($userId, 'record', (int) $old['test_id'], $old['test_code'], 'delete', $reason, record_values($old), []);
        $pdo->prepare('DELETE FROM test_remark WHERE test_id = ?')->execute([$old['test_id']]);
        $pdo->prepare('DELETE FROM test_record WHERE test_id = ?')->execute([$old['test_id']]);
        return $old['test_code'] . ' deleted.';
    });
}

/* ---------- Summary cards ---------- */

function testing_summary(): array
{
    [$select, $from] = batch_sql();
    $t = row_of('SELECT COUNT(*) AS total, SUM((' . test_status_sql() . ") = 'pass') AS passed FROM v_test_record t");
    $pending = row_of("SELECT COUNT(*) AS n FROM ({$select} {$from}) x WHERE x.clearance = 'pending'");
    return [
        'total'   => (int) $t['total'],
        'passed'  => (int) $t['passed'],
        'failed'  => (int) $t['total'] - (int) $t['passed'],
        'pending' => (int) $pending['n'],
    ];
}

/* ---------- Batches ---------- */

/** SELECT list and FROM of a batch as the table and the form show it. */
function batch_sql(): array
{
    $latest = fn (string $field) => "(SELECT t.test_result FROM v_test_record t WHERE t.tested_batch_id = b.batch_id AND t.batch_field = '$field'
                                      ORDER BY t.created_at DESC, t.test_id DESC LIMIT 1)";
    $select = 'SELECT b.batch_id, b.batch_code, b.stage, b.created_at, b.updated_at, b.liters,
                      p.appearance, p.biodiesel_kg, p.glycerol_kg,
                      (SELECT GROUP_CONCAT(DISTINCT n.bin_code ORDER BY n.bin_code SEPARATOR \', \') FROM v_batch_source s JOIN bin n ON n.bin_id = s.bin_id WHERE s.batch_id = b.batch_id) AS source,
                      ' . $latest('ffa') . ' AS ffa, ' . $latest('moisture') . ' AS moisture,
                      CASE WHEN b.stage = ' . BATCH_RELEASE_STAGE . " THEN 'released' ELSE COALESCE(d.decision, 'pending') END AS clearance";
    $from = 'FROM v_batch b LEFT JOIN batch_profile p ON p.batch_id = b.batch_id LEFT JOIN batch_decision d ON d.batch_id = b.batch_id';
    return [$select, $from];
}

function batch_out(array $r): array
{
    $kg = round((float) $r['liters'] * LITERS_TO_KG, 2);
    return [
        'id' => (int) $r['batch_id'], 'code' => $r['batch_code'], 'source' => $r['source'] ?? '', 'date' => substr($r['created_at'], 0, 10),
        'starting_kg' => $kg, 'ffa' => $r['ffa'] === null ? null : (float) $r['ffa'], 'moisture' => $r['moisture'] === null ? null : (float) $r['moisture'],
        'appearance' => $r['appearance'] ?? '', 'biodiesel' => $r['biodiesel_kg'] === null ? null : (float) $r['biodiesel_kg'],
        'glycerol' => $r['glycerol_kg'] === null ? null : (float) $r['glycerol_kg'],
        'conversion' => $r['biodiesel_kg'] !== null && $kg > 0 ? (int) round($r['biodiesel_kg'] / $kg * 100) : null,
        'clearance' => $r['clearance'], 'version' => $r['updated_at'],
    ];
}

function admin_batches(array $f): array
{
    [$select, $from] = batch_sql();
    $where = ['1=1'];
    $args  = [];
    if ($f['q'] !== '') {
        $where[] = 'b.batch_code LIKE ?';
        $args[]  = like($f['q']);
    }
    if ($from_date = since($f['days'])) {
        $where[] = 'b.created_at >= ?';
        $args[]  = $from_date;
    }
    if ($f['bin'] !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM v_batch_source s JOIN bin n ON n.bin_id = s.bin_id WHERE s.batch_id = b.batch_id AND n.bin_code = ?)';
        $args[]  = $f['bin'];
    }
    if (isset(CLEARANCE[$f['status']])) {
        $where[] = ($f['status'] === 'released') ? 'b.stage = ' . BATCH_RELEASE_STAGE
                 : ($f['status'] === 'pending' ? 'b.stage < ' . BATCH_RELEASE_STAGE . ' AND d.decision IS NULL' : 'b.stage < ' . BATCH_RELEASE_STAGE . ' AND d.decision = ?');
        if (!in_array($f['status'], ['released', 'pending'], true)) {
            $args[] = $f['status'];
        }
    }
    $out = paged($select, $from . ' WHERE ' . implode(' AND ', $where), $args, 'b.created_at DESC, b.batch_id DESC', $f['page']);
    $out['rows'] = array_map('batch_out', $out['rows']);
    return $out;
}

/** Everything the Edit Batch form shows. */
function batch_detail(int $id): array
{
    [$select, $from] = batch_sql();
    $r = row_of("$select $from WHERE b.batch_id = ?", [$id]);
    if (!$r) {
        throw new ApiError('That batch no longer exists.', 404);
    }
    $b = batch_out($r);
    $b['sources'] = rows_of('SELECT s.pickup_id, p.pickup_code, n.bin_code, s.liters FROM batch_source s
                               JOIN pickup_request p ON p.pickup_id = s.pickup_id JOIN bin n ON n.bin_id = p.pickup_bin_id
                              WHERE s.batch_id = ? ORDER BY p.pickup_code', [$id]);
    $steps = array_column(rows_of('SELECT * FROM batch_step WHERE batch_id = ?', [$id]), null, 'step');
    $used  = rows_of('SELECT br.step, br.amount, g.reagent_name, g.reagent_kind FROM batch_reagent br JOIN reagent g ON g.reagent_id = br.reagent_id WHERE br.batch_id = ?', [$id]);
    foreach (BATCH_STEPS as $x => $step) {
        foreach (STEP_FIELDS as $key => [$col]) {
            $v = $steps[$step][$col] ?? null;
            $b["{$x}_$key"] = $v === null ? '' : trim_decimal((string) $v);
        }
        foreach (['catalyst', 'alcohol'] as $kind) {
            $hit = current(array_filter($used, fn ($u) => $u['step'] === $step && $u['reagent_kind'] === $kind)) ?: null;
            $b["{$x}_{$kind}_amt"] = $hit ? trim_decimal((string) $hit['amount']) : '';
            $b["{$x}_$kind"] = $hit['reagent_name'] ?? ($kind === 'alcohol' ? 'Methanol' : ($x === 'e' ? 'H2SO4' : 'KOH'));
        }
    }
    return $b;
}

/** The form values with readable labels, for the version history. */
function batch_values(array $b): array
{
    $v = [
        'Source' => implode(', ', array_map(fn ($s) => $s['bin_code'] . ' (' . $s['pickup_code'] . ')', $b['sources'])),
        'Date converted' => $b['date'], 'Starting UCO (kg)' => $b['starting_kg'], 'Initial FFA (%)' => $b['ffa'], 'Moisture (%)' => $b['moisture'],
        'Appearance' => $b['appearance'],
    ];
    foreach (BATCH_STEPS as $x => $step) {
        $p = ucfirst($step) . ': ';
        $v[$p . 'catalyst'] = $b["{$x}_catalyst_amt"] === '' ? '' : $b["{$x}_catalyst_amt"] . ' g ' . $b["{$x}_catalyst"];
        $v[$p . 'alcohol']  = $b["{$x}_alcohol_amt"] === '' ? '' : $b["{$x}_alcohol_amt"] . ' L ' . $b["{$x}_alcohol"];
        foreach (STEP_FIELDS as $key => [, $label]) {
            $v[$p . $label] = $b["{$x}_$key"];
        }
    }
    return $v + ['Biodiesel (kg)' => $b['biodiesel'], 'Glycerol (kg)' => $b['glycerol'], 'Clearance' => CLEARANCE[$b['clearance']]];
}

/** Initial FFA / moisture typed on the batch form become a feedstock test, so each reading is stored once. */
function record_batch_reading(int $userId, string $batchCode, string $field, float $value): void
{
    $c = row_of("SELECT p.parameter_name, p.category, s.standard_name, sp.* FROM standard_parameter sp
                   JOIN test_parameter p ON p.parameter_id = sp.parameter_id JOIN test_standard s ON s.standard_id = sp.standard_id
                  WHERE p.batch_field = ? ORDER BY (s.standard_name = 'Custom') DESC, s.standard_id LIMIT 1", [$field]);
    if (!$c) {
        throw new ApiError('Add a limit for the ' . ($field === 'ffa' ? 'FFA' : 'moisture') . ' test in Configuration first.', 422);
    }
    create_test_record($userId, [
        'batch_code' => $batchCode, 'category' => $c['category'], 'parameter' => $c['parameter_name'], 'standard' => $c['standard_name'],
        'result' => $value, 'unit' => $c['unit'], 'limit' => $c['limit_value'], 'limit_unit' => $c['unit'], 'limit_type' => $c['limit_type'], 'method' => $c['method'],
    ]);
}

/** Appearance, yields, and the two process steps with their reagents (batch_profile, batch_step, batch_reagent). Used by the admin's Edit Batch and the operator's Record process. */
function write_batch_process(PDO $pdo, int $id, array $in): void
{
    $appearance = trim((string) ($in['appearance'] ?? ''));
    if (mb_strlen($appearance) > 80) {
        throw new ApiError('Appearance can be up to 80 characters.', 422);
    }
    $pdo->prepare('INSERT INTO batch_profile (batch_id, appearance, biodiesel_kg, glycerol_kg) VALUES (?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE appearance = VALUES(appearance), biodiesel_kg = VALUES(biodiesel_kg), glycerol_kg = VALUES(glycerol_kg)')
        ->execute([$id, $appearance ?: null, opt_number($in['biodiesel'] ?? '', 'Biodiesel', 100000), opt_number($in['glycerol'] ?? '', 'Glycerol', 100000)]);

    // Process steps and the reagents each one used (batch_reagent).
    $pdo->prepare('DELETE FROM batch_step WHERE batch_id = ?')->execute([$id]);
    foreach (BATCH_STEPS as $x => $step) {
        $values = [];
        foreach (STEP_FIELDS as $key => [, $label, $max]) {
            $raw = trim((string) ($in["{$x}_$key"] ?? ''));
            if ($key === 'ratio') {
                $raw = trim(preg_replace('/\s*:\s*1\s*$/', '', $raw));   // "6 : 1" -> 6
            }
            $values[] = opt_number($raw, $label, $max);
        }
        $used = [];
        foreach (['catalyst', 'alcohol'] as $kind) {
            $amount = opt_number($in["{$x}_{$kind}_amt"] ?? '', ucfirst($kind) . ' amount', 100000);
            if ($amount === null) {
                continue;
            }
            $g = row_of('SELECT reagent_id FROM reagent WHERE reagent_name = ? AND reagent_kind = ?', [(string) ($in["{$x}_$kind"] ?? ''), $kind]);
            if (!$g) {
                throw new ApiError("Choose the $kind.", 422);
            }
            $used[$g['reagent_id']] = $amount;
        }
        if (!$used && !array_filter($values, fn ($v) => $v !== null)) {
            continue;
        }
        $cols = implode(', ', array_column(STEP_FIELDS, 0));
        $pdo->prepare("INSERT INTO batch_step (batch_id, step, $cols) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")->execute([$id, $step, ...$values]);
        foreach ($used as $reagent => $amount) {
            $pdo->prepare('INSERT INTO batch_reagent (batch_id, step, reagent_id, amount) VALUES (?, ?, ?, ?)')->execute([$id, $step, $reagent, $amount]);
        }
    }
}

function save_batch(int $userId, array $in): string
{
    $reason = need_reason($in);
    return in_transaction(function (PDO $pdo) use ($userId, $in, $reason) {
        $id = (int) ($in['id'] ?? 0);
        row_of('SELECT batch_id FROM batch WHERE batch_id = ? FOR UPDATE', [$id]);
        $old = batch_detail($id);
        check_version($old['version'], $in);
        $row     = row_of('SELECT batch_code, stage FROM batch WHERE batch_id = ?', [$id]);
        $code    = $row['batch_code'];
        $shipped = (bool) row_of('SELECT 1 AS x FROM delivery_batch WHERE batch_id = ? LIMIT 1', [$id]);
        $date    = test_date((string) ($in['date'] ?? ''));

        // Source pickup and starting oil (batch_source). A batch made from several pickups keeps its split.
        if (count($old['sources']) === 1) {
            $src    = $old['sources'][0];
            $pickup = (int) ($in['pickup_id'] ?? $src['pickup_id']);
            $kg     = opt_number($in['starting_kg'] ?? '', 'Starting UCO', 100000);
            if ($kg === null || $kg <= 0) {
                throw new ApiError('Enter the starting UCO in kg.', 422);
            }
            $liters = abs($kg - $old['starting_kg']) < 0.05 ? (float) $src['liters'] : round($kg / LITERS_TO_KG, 2);
            if ($pickup !== (int) $src['pickup_id'] || $liters !== (float) $src['liters']) {
                if ($shipped) {
                    throw new ApiError("$code is on a delivery order, so its source and starting oil are fixed.", 409);
                }
                $p = row_of("SELECT pickup_code, pickup_collected_volume AS v, pickup_status FROM pickup_request WHERE pickup_id = ? FOR UPDATE", [$pickup]);
                if (!$p || $p['pickup_status'] !== 'collected') {
                    throw new ApiError('Choose a collected pickup.', 422);
                }
                $left = round((float) $p['v'] - (float) row_of('SELECT COALESCE(SUM(liters), 0) AS n FROM batch_source WHERE pickup_id = ? AND batch_id <> ?', [$pickup, $id])['n'], 2);
                if ($liters > $left + 0.1) {
                    throw new ApiError($p['pickup_code'] . ' only has ' . round($left * LITERS_TO_KG, 1) . ' kg left for this batch.', 422);
                }
                $pdo->prepare('UPDATE batch_source SET pickup_id = ?, liters = ? WHERE batch_id = ? AND pickup_id = ?')
                    ->execute([$pickup, min($liters, $left), $id, $src['pickup_id']]);
            }
        }
        $collected = row_of('SELECT MAX(DATE(p.pickup_collected_time)) AS d FROM batch_source s JOIN pickup_request p ON p.pickup_id = s.pickup_id WHERE s.batch_id = ?', [$id])['d'];
        if ($collected && $date < $collected) {
            throw new ApiError("The conversion date cannot be before the oil was collected ($collected).", 422);
        }

        write_batch_process($pdo, $id, $in);

        foreach (['ffa' => ['ffa', 'Initial FFA'], 'moisture' => ['moisture', 'Moisture']] as $field => [$key, $label]) {
            $v = opt_number($in[$key] ?? '', $label, 100);
            if ($v !== null && ($old[$key] === null || abs($v - $old[$key]) >= 0.005)) {
                record_batch_reading($userId, $code, $field, $v);
            }
        }

        $pdo->prepare('UPDATE batch SET created_at = ?, updated_at = ? WHERE batch_id = ?')
            ->execute([$date . substr(row_of('SELECT created_at FROM batch WHERE batch_id = ?', [$id])['created_at'], 10), date('Y-m-d H:i:s'), $id]);

        $want = (string) ($in['clearance'] ?? $old['clearance']);
        if (!isset(CLEARANCE[$want])) {
            throw new ApiError('Choose a clearance status.', 422);
        }
        if ($want !== $old['clearance']) {
            if ($old['clearance'] === 'released') {
                if ($shipped) {
                    throw new ApiError("$code is on a delivery order, so it stays Released.", 409);
                }
                $pdo->prepare('UPDATE batch SET stage = ? WHERE batch_id = ?')->execute([BATCH_RELEASE_STAGE - 1, $id]);
                $pdo->prepare('DELETE FROM batch_stage_log WHERE batch_id = ? AND stage_no = ?')->execute([$id, BATCH_RELEASE_STAGE]);
            }
            $pdo->prepare('DELETE FROM batch_decision WHERE batch_id = ?')->execute([$id]);
            if ($want === 'released') {
                release_batch($userId, $id);   // same rule as Logistics: only a batch in Processing can be released
            } elseif ($want !== 'pending') {
                $pdo->prepare('INSERT INTO batch_decision (batch_id, decision, decided_by, decided_at) VALUES (?, ?, ?, ?)')
                    ->execute([$id, $want, $userId, date('Y-m-d H:i:s')]);
            }
        }

        $before = batch_values($old);
        $after  = batch_values(batch_detail($id));
        if ($before == $after) {
            throw new ApiError('Nothing was changed.', 422);
        }
        audit($userId, 'batch', $id, $code, 'edit', $reason, $before, $after);
        return "$code saved as a new version.";
    });
}

function delete_batch(int $userId, array $in): string
{
    $reason = need_reason($in);
    return in_transaction(function (PDO $pdo) use ($userId, $in, $reason) {
        $id = (int) ($in['id'] ?? 0);
        row_of('SELECT batch_id FROM batch WHERE batch_id = ? FOR UPDATE', [$id]);
        $old  = batch_detail($id);
        $code = $old['code'];
        if ($old['clearance'] === 'released' || row_of('SELECT 1 AS x FROM delivery_batch WHERE batch_id = ? LIMIT 1', [$id])) {
            throw new ApiError("$code is released or on a delivery order and cannot be deleted.", 409);
        }
        if (row_of('SELECT 1 AS x FROM test_record WHERE tested_batch_id = ? LIMIT 1', [$id])) {
            throw new ApiError("$code still has test records. Delete those first.", 409);
        }
        audit($userId, 'batch', $id, $code, 'delete', $reason, batch_values($old), []);
        $pdo->prepare('DELETE FROM batch WHERE batch_id = ?')->execute([$id]);   // sources, stages, steps and decision cascade
        return "$code deleted. Its oil is available for a new batch again.";
    });
}

/** New Batch window: one linked pickup and its starting weight. */
function admin_create_batch(int $userId, array $in): string
{
    $pickup = (int) ($in['pickup_id'] ?? 0);
    $kg     = opt_number($in['starting_kg'] ?? '', 'Starting UCO', 100000);
    if (!$pickup || !$kg) {
        throw new ApiError('Choose a pickup task and enter the starting UCO.', 422);
    }
    $left = (float) (row_of('SELECT remaining FROM v_pickup_remaining WHERE pickup_id = ?', [$pickup])['remaining'] ?? 0);
    $liters = round($kg / LITERS_TO_KG, 2);
    if (abs($liters - $left) <= 0.1) {
        $liters = $left;   // "all of it", allowing for the kg rounding
    }
    return create_batch($userId, (string) ($in['date'] ?? ''), [['pickup_id' => $pickup, 'liters' => $liters]]);
}

/* ---------- Configuration (standard_parameter) ---------- */

function config_list(array $f): array
{
    $where = ['1=1'];
    $args  = [];
    if ($f['q'] !== '') {
        $where[] = 'p.parameter_name LIKE ?';
        $args[]  = like($f['q']);
    }
    if (in_array($f['category'], TEST_CATEGORIES, true)) {
        $where[] = 'p.category = ?';
        $args[]  = $f['category'];
    }
    if ($f['standard'] !== '') {
        $where[] = 's.standard_name = ?';
        $args[]  = $f['standard'];
    }
    $out = paged(
        'SELECT sp.*, p.parameter_name, p.category, p.is_required, s.standard_name',
        'FROM standard_parameter sp JOIN test_parameter p ON p.parameter_id = sp.parameter_id JOIN test_standard s ON s.standard_id = sp.standard_id
          WHERE ' . implode(' AND ', $where),
        $args, 'p.category, p.parameter_name, s.standard_name', $f['page']
    );
    $out['rows'] = array_map(fn ($r) => [
        'id' => $r['standard_id'] . '-' . $r['parameter_id'], 'parameter_id' => (int) $r['parameter_id'], 'parameter' => $r['parameter_name'],
        'category' => $r['category'], 'standard' => $r['standard_name'], 'limit_type' => $r['limit_type'], 'limit' => trim_decimal($r['limit_value']),
        'unit' => $r['unit'], 'method' => $r['method'], 'required' => (bool) $r['is_required'], 'version' => $r['updated_at'],
    ], $out['rows']);
    return $out;
}

function config_values(array $r): array
{
    return [
        'Limit' => ($r['limit_type'] === 'min' ? '≥ ' : '≤ ') . trim_decimal($r['limit_value']) . ' ' . $r['unit'],
        'Method' => $r['method'], 'Required test' => $r['is_required'] ? 'Yes' : 'No',
    ];
}

/** $mode: 'create', 'edit' or 'delete'. */
function save_config(int $userId, array $in, string $mode): string
{
    $reason = $mode === 'create' ? 'New limit' : need_reason($in);
    return in_transaction(function (PDO $pdo) use ($userId, $in, $mode, $reason) {
        if ($mode === 'create') {
            $category = (string) ($in['category'] ?? '');
            if (!in_array($category, TEST_CATEGORIES, true)) {
                throw new ApiError('Choose what is tested.', 422);
            }
            $pid = lookup_id($pdo, 'test_parameter', ['category' => $category, 'parameter_name' => need_text($in, 'parameter', 'the parameter', 80)]);
            $sid = lookup_id($pdo, 'test_standard', ['standard_name' => need_text($in, 'standard', 'the standard', 40)]);
        } else {
            [$sid, $pid] = array_map('intval', explode('-', (string) ($in['id'] ?? '') . '-'));
        }
        $find = fn () => row_of('SELECT sp.*, p.is_required, p.parameter_name, s.standard_name FROM standard_parameter sp
                                   JOIN test_parameter p ON p.parameter_id = sp.parameter_id JOIN test_standard s ON s.standard_id = sp.standard_id
                                  WHERE sp.standard_id = ? AND sp.parameter_id = ? FOR UPDATE', [$sid, $pid]);
        $old = $find();
        if ($mode === 'create' && $old) {
            throw new ApiError('That standard already has a limit for this parameter. Edit it instead.', 409);
        }
        if ($mode !== 'create' && !$old) {
            throw new ApiError('That limit no longer exists.', 404);
        }
        if ($mode === 'edit') {
            check_version($old['updated_at'], $in);
        }
        if ($mode === 'delete') {
            $pdo->prepare('DELETE FROM standard_parameter WHERE standard_id = ? AND parameter_id = ?')->execute([$sid, $pid]);
            $name = $old['standard_name'] . ' · ' . $old['parameter_name'];
            audit($userId, 'config', $pid, $name, 'delete', $reason, config_values($old), []);
            return "$name removed. Saved test records keep their own limit.";
        }
        $type = (string) ($in['limit_type'] ?? '');
        if (!isset(TEST_LIMIT_TYPES[$type]) || !is_numeric($in['limit'] ?? '') || abs((float) $in['limit']) >= 1e7) {
            throw new ApiError('Enter the limit as ≤ or ≥ and a number.', 422);
        }
        $pdo->prepare('INSERT INTO standard_parameter (standard_id, parameter_id, limit_type, limit_value, unit, method, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE limit_type = VALUES(limit_type), limit_value = VALUES(limit_value), unit = VALUES(unit), method = VALUES(method), updated_at = VALUES(updated_at)')
            ->execute([$sid, $pid, $type, round((float) $in['limit'], 4), need_text($in, 'unit', 'the unit', 20), need_text($in, 'method', 'the method', 80), date('Y-m-d H:i:s')]);
        $pdo->prepare('UPDATE test_parameter SET is_required = ? WHERE parameter_id = ?')->execute([empty($in['required']) ? 0 : 1, $pid]);
        $new  = $find();
        $name = $new['standard_name'] . ' · ' . $new['parameter_name'];
        if ($mode === 'edit' && config_values($old) === config_values($new)) {
            throw new ApiError('Nothing was changed.', 422);
        }
        audit($userId, 'config', $pid, $name, $mode, $reason, $old ? config_values($old) : [], config_values($new));
        return "$name saved.";
    });
}

/* ---------- Activity Log: read from where each fact already lives, nothing is copied ---------- */

function admin_activity(array $f): array
{
    $union = "(
        SELECT CONCAT('t', t.test_id) AS id, t.recorded_at AS at, t.created_by AS uid, 'Created' AS action, 'record' AS area, t.test_code AS ref,
               CONCAT(t.test_parameter, ' on ', b.batch_code) AS detail, NULL AS snapshot
          FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id
        UNION ALL
        SELECT CONCAT('m', m.remark_id), m.created_at, m.author_id, 'Remarked', 'record', t.test_code, m.body, NULL
          FROM test_remark m JOIN test_record t ON t.test_id = m.test_id
        UNION ALL
        SELECT CONCAT('s', l.batch_id, '-', l.stage_no), l.entered_at, l.entered_by, IF(l.stage_no = 0, 'Created', 'Moved'), 'batch', b.batch_code,
               CONCAT('Stage: ', s.stage_name), NULL
          FROM batch_stage_log l JOIN batch b ON b.batch_id = l.batch_id JOIN batch_stage s ON s.stage_no = l.stage_no
        UNION ALL
        SELECT CONCAT('a', a.log_id), a.changed_at, a.changed_by, CASE a.action WHEN 'create' THEN 'Created' WHEN 'edit' THEN 'Edited' ELSE 'Deleted' END,
               a.area, a.ref_code, a.reason, a.snapshot
          FROM audit_log a
    )";
    $where = ['1=1'];
    $args  = [];
    if ($f['q'] !== '') {
        $where[] = "(x.ref LIKE ? OR u.full_name LIKE ?)";
        array_push($args, like($f['q']), like($f['q']));
    }
    if ($from = since($f['days'])) {
        $where[] = 'x.at >= ?';
        $args[]  = $from;
    }
    if (in_array($f['area'], ['record', 'batch', 'config'], true)) {
        $where[] = 'x.area = ?';
        $args[]  = $f['area'];
    }
    $out = paged('SELECT x.*, u.full_name', "FROM $union x LEFT JOIN v_user_name u ON u.credential_id = x.uid WHERE " . implode(' AND ', $where),
                 $args, 'x.at DESC, x.id DESC', $f['page']);
    $out['rows'] = array_map(fn ($r) => [
        'id' => $r['id'], 'at' => $r['at'], 'user' => $r['full_name'] ?? 'System', 'action' => $r['action'], 'area' => $r['area'],
        'ref' => $r['ref'], 'detail' => $r['detail'], 'changes' => $r['snapshot'] ? snapshot_changes($r['snapshot']) : [],
    ], $out['rows']);
    return $out;
}

/* ---------- Lists for the dropdowns ---------- */

function testing_meta(): array
{
    [$select, $from] = batch_sql();
    $next = row_of("SELECT last_number FROM code_counters WHERE counter_key = 'UCO' AND year_code = ?", [date('y')]);
    return [
        'today'      => date('Y-m-d'),
        'next_batch' => sprintf('UCO-%s-%04d', date('y'), (int) ($next['last_number'] ?? 0) + 1),
        'batches'    => array_map(fn ($r) => array_intersect_key(batch_out($r), array_flip(['code', 'source', 'starting_kg', 'clearance'])),
                                  rows_of("$select $from ORDER BY b.batch_id DESC")),
        'bins'       => rows_of('SELECT bin_code FROM bin ORDER BY bin_code', [], PDO::FETCH_COLUMN),
        'pickups'    => array_map(fn ($r) => [
            'id' => (int) $r['pickup_id'], 'code' => $r['pickup_code'], 'bin' => $r['bin_code'], 'kg' => round((float) $r['remaining'] * LITERS_TO_KG, 2),
        ], rows_of('SELECT r.pickup_id, p.pickup_code, n.bin_code, r.remaining FROM v_pickup_remaining r JOIN pickup_request p ON p.pickup_id = r.pickup_id
                      JOIN bin n ON n.bin_id = p.pickup_bin_id WHERE r.remaining > 0 ORDER BY p.pickup_collected_time DESC, p.pickup_id DESC')),
        'standards'  => rows_of('SELECT standard_name FROM test_standard ORDER BY standard_name', [], PDO::FETCH_COLUMN),
        'parameters' => rows_of('SELECT category, parameter_name AS name FROM test_parameter ORDER BY category, parameter_name'),
        'limits'     => array_map(fn ($r) => ['limit' => trim_decimal($r['limit'])] + $r, rows_of(
            'SELECT p.category, p.parameter_name AS parameter, s.standard_name AS standard, sp.limit_type, sp.limit_value AS `limit`, sp.unit, sp.method
               FROM standard_parameter sp JOIN test_parameter p ON p.parameter_id = sp.parameter_id JOIN test_standard s ON s.standard_id = sp.standard_id
              ORDER BY s.standard_name')),
        'units'      => rows_of('SELECT unit FROM standard_parameter UNION SELECT test_unit FROM test_record UNION SELECT limit_unit FROM test_record ORDER BY 1', [], PDO::FETCH_COLUMN),
        'testers'    => rows_of('SELECT tester_name FROM lab_tester ORDER BY tester_name', [], PDO::FETCH_COLUMN),
        'reagents'   => rows_of('SELECT reagent_name AS name, reagent_kind AS kind FROM reagent ORDER BY reagent_id'),
    ];
}
