<?php
declare(strict_types=1);
require_once __DIR__ . '/report_files.php';

const REPORT_DIR = __DIR__ . '/../storage/reports/';
const REPORT_KEEP_DAYS = 30;   // how long an admin's own report stays downloadable
const REPORT_PAGE = 5;

function rows(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(); }

function report_type(string $key): array
{
    $t = rows('SELECT * FROM report_type WHERE type_key = ?', [$key])[0] ?? throw new ApiError('Pick a report type.');
    if (!$t['is_available']) throw new ApiError($t['type_name'] . ' has no data in BioLoop yet.');
    return $t;
}

/** The tables of one report. $keys = content to include; names only appear when 'personal' is one of them. */
function report_tables(array $keys, ?string $from, ?string $to, ?int $scope, string $scopeKind): array
{
    $person = in_array('personal', $keys, true);
    $name = fn (string $col) => $person ? "(SELECT full_name FROM v_user_name WHERE credential_id = $col)" : "'Hidden'";
    // [title, date column, scope column, SQL, chart: label column => value column]
    $q = [
        'bins' => ['Bin status', null, 'bin_id', "SELECT bin_code Bin, bin_status Status, bin_current_volume Liters, bin_capacity Capacity, ROUND(bin_current_volume*0.915,2) `Weight kg` FROM bin WHERE 1", ['Bin', 'Liters']],
        'deposits' => ['Bin deposits', 'd.deposited_at', 'd.bin_id', "SELECT b.bin_code Bin, d.deposited_at Deposited, d.deposit_volume Liters, d.deposit_weight `Weight kg` FROM deposit d JOIN bin b USING (bin_id) WHERE 1", ['Bin', 'Liters']],
        'batches' => ['Batch records', 'b.created_at', 'b.batch_id', "SELECT b.batch_code Batch, s.stage_name Stage, b.liters Liters, b.created_at Created FROM v_batch b JOIN batch_stage s ON s.stage_no=b.stage WHERE 1", ['Batch', 'Liters']],
        'sources' => ['Feedstock sources', 'b.created_at', 'b.batch_id', "SELECT b.batch_code Batch, p.pickup_code Pickup, n.bin_code Bin, s.liters Liters FROM batch_source s JOIN batch b USING (batch_id) JOIN pickup_request p USING (pickup_id) JOIN bin n ON n.bin_id=p.pickup_bin_id WHERE 1", null],
        'results' => ['Test results', 't.recorded_at', 't.tested_batch_id', "SELECT t.test_code Test, b.batch_code Batch, t.test_parameter Parameter, t.test_result Result, t.limit_type `Limit type`, t.test_limit `Limit`, IF((t.limit_type='max' AND t.test_result<=t.test_limit) OR (t.limit_type='min' AND t.test_result>=t.test_limit),'Pass','Fail') Verdict FROM v_test_record t JOIN batch b ON b.batch_id=t.tested_batch_id WHERE 1", null],
        'donations' => ['Donations', 'd.scanned_at', null, "SELECT d.entry_code Entry, {$name('d.donor_id')} Donor, b.bin_code Bin, d.status Status, p.deposit_volume Liters, d.scanned_at Scanned FROM donor_deposit d JOIN bin b USING (bin_id) LEFT JOIN deposit p ON p.deposit_id=d.deposit_id WHERE 1", ['Bin', 'Liters']],
        'balances' => ['Reward balances', null, null, "SELECT donor_code Donor, " . ($person ? 'donor_name' : "'Hidden'") . " Name, balance Balance, earned Earned, liters Liters, tier Tier FROM v_donor_rewards WHERE 1", ['Donor', 'Balance']],
        'pickups' => ['Pickups', 'p.pickup_requested_at', null, "SELECT p.pickup_code Pickup, b.bin_code Bin, p.pickup_status Status, p.pickup_collected_volume Liters, p.pickup_requested_at Requested, {$name('p.pickup_collected_by')} `Collected by` FROM pickup_request p JOIN bin b ON b.bin_id=p.pickup_bin_id WHERE 1", ['Bin', 'Liters']],
        'deliveries' => ['Deliveries', 'd.created_at', null, "SELECT d.delivery_code Delivery, r.recipient_name Recipient, d.status Status, t.liters Liters, d.scheduled_date Scheduled, d.delivered_at Delivered FROM delivery_order d JOIN recipient r USING (recipient_id) LEFT JOIN v_delivery_total t USING (delivery_id) WHERE 1", null],
        'indicators' => ['System indicators', null, null, "SELECT 'Bins' Indicator, COUNT(*) Value FROM bin UNION ALL SELECT 'Liters in bins', COALESCE(SUM(bin_current_volume),0) FROM bin UNION ALL SELECT 'Batches', COUNT(*) FROM batch UNION ALL SELECT 'Test records', COUNT(*) FROM test_record UNION ALL SELECT 'Pickups', COUNT(*) FROM pickup_request UNION ALL SELECT 'Deliveries', COUNT(*) FROM delivery_order", null],
    ];
    $out = [];
    foreach (array_intersect_key($q, array_flip($keys)) as [$title, $date, $scopeCol, $sql, $chart]) {
        $p = [];
        if ($date && $from) { $sql .= " AND $date >= ?"; $p[] = $from; }
        if ($date && $to)   { $sql .= " AND $date < ? + INTERVAL 1 DAY"; $p[] = $to; }
        if ($scope && $scopeCol && ($scopeKind !== 'bin' || str_ends_with($scopeCol, 'bin_id'))) { $sql .= " AND $scopeCol = ?"; $p[] = $scope; }
        $r = rows($sql, $p);
        $bars = [];
        if ($chart) foreach ($r as $row) $bars[$row[$chart[0]]] = ($bars[$row[$chart[0]]] ?? 0) + (float) $row[$chart[1]];
        $s = db()->prepare($sql . ' LIMIT 0'); $s->execute($p);
        $head = [];
        for ($i = 0; $i < $s->columnCount(); $i++) $head[] = $s->getColumnMeta($i)['name'];
        $out[] = ['name' => $title, 'head' => $head, 'rows' => array_map(fn ($x) => array_values(array_map(fn ($v) => $v ?? '', $x)), $r), 'chart' => array_slice($bars, 0, 15, true)];
    }
    return $out;
}

/** Writes the file and records the run with its sections. */
function save_run(int $uid, array $type, array $o): int
{
    $tables = report_tables($o['content'], $o['from'], $o['to'], $o['scope'], $type['scope_kind']);
    $has = fn (string $s) => in_array($s, $o['sections'], true);
    $final = [];
    if ($has('summary')) $final[] = ['name' => 'Summary', 'head' => ['Section', 'Records'], 'rows' => array_map(fn ($t) => [$t['name'], count($t['rows'])], $tables), 'chart' => []];
    foreach ($tables as $t) {
        if (!$has('tables')) { $t['head'] = []; $t['rows'] = []; }
        if (!$has('charts')) $t['chart'] = [];
        if ($t['rows'] || $t['head'] || $t['chart']) $final[] = $t;
    }
    if ($has('remarks')) {
        $where = ''; $p = [];
        if ($o['from']) { $where .= ' AND r.created_at >= ?'; $p[] = $o['from']; }
        if ($o['scope'] && $type['scope_kind'] === 'batch') { $where .= ' AND t.tested_batch_id = ?'; $p[] = $o['scope']; }
        $r = rows("SELECT t.test_code, n.full_name, r.body, r.created_at FROM test_remark r JOIN test_record t USING (test_id) JOIN user_credentials u ON u.credential_id=r.author_id AND u.access_level='adviser' JOIN v_user_name n ON n.credential_id=r.author_id WHERE 1$where ORDER BY r.created_at", $p);
        $final[] = ['name' => 'Adviser remarks', 'head' => ['Test', 'Adviser', 'Remark', 'Date'], 'rows' => array_map('array_values', $r), 'chart' => []];
        $final[] = ['name' => 'Sign-offs', 'head' => ['Role', 'Name', 'Signature', 'Date'], 'rows' => [['Prepared by', '', '', ''], ['Adviser', '', '', '']], 'chart' => []];
    }
    $purposes = ['internal' => 'Internal monitoring', 'adviser' => 'Adviser submission', 'evaluator' => 'Evaluator submission'];
    $doc = ['title' => 'BioLoop - ' . $type['type_name'], 'tables' => $final, 'meta' => [
        'Purpose: ' . $purposes[$o['purpose']], 'Scope: ' . $o['label'],
        'Period: ' . ($o['from'] ? $o['from'] . ' to ' . $o['to'] : 'All time'), 'Generated: ' . date('Y-m-d H:i')]];
    $file = bin2hex(random_bytes(16)) . '.' . $o['format'];
    $bytes = match ($o['format']) { 'pdf' => write_pdf($doc), 'xlsx' => write_xlsx($doc), 'csv' => write_csv($doc) };
    if (!is_dir(REPORT_DIR)) mkdir(REPORT_DIR, 0775, true);
    if (file_put_contents(REPORT_DIR . $file, $bytes) === false) throw new ApiError('Could not save the file. Make storage/reports writable.', 500);

    return in_transaction(function (PDO $pdo) use ($uid, $type, $o, $file) {
        $pdo->prepare('INSERT INTO report_run (type_id, request_id, purpose, file_format, scope_label, file_name, created_by, created_at, expires_at) VALUES (?,?,?,?,?,?,?,NOW(),NOW() + INTERVAL ? HOUR)')
            ->execute([$type['type_id'], $o['request'] ?? null, $o['purpose'], $o['format'], $o['label'], $file, $uid, $o['hours'] ?? REPORT_KEEP_DAYS * 24]);
        $id = (int) $pdo->lastInsertId();
        $ins = $pdo->prepare('INSERT INTO report_run_section SELECT ?, section_id FROM report_section WHERE section_key = ?');
        foreach ($o['sections'] as $s) $ins->execute([$id, $s]);
        return $id;
    });
}

function generate_report(int $uid, array $in): int
{
    $type = report_type((string) ($in['type'] ?? ''));
    $format = (string) ($in['format'] ?? '');
    $purpose = (string) ($in['purpose'] ?? '');
    if (!in_array($format, ['pdf', 'xlsx', 'csv'], true) || !in_array($purpose, ['internal', 'adviser', 'evaluator'], true)) throw new ApiError('Pick a format and purpose.');
    $sections = array_values(array_intersect(['summary', 'tables', 'charts', 'remarks'], (array) ($in['sections'] ?? [])));
    if ($format !== 'pdf') $sections = array_values(array_diff($sections, ['charts']));
    if (!$sections) throw new ApiError('Tick at least one section.');
    $days = (int) ($in['days'] ?? 30);
    $scope = (int) ($in['scope'] ?? 0) ?: null;
    $label = 'All';
    if ($scope && $type['scope_kind'] !== 'none') {
        $label = array_column(report_scopes()[$type['scope_kind']], 'label', 'id')[$scope] ?? throw new ApiError('That record no longer exists.');
    }
    $content = array_column(rows('SELECT c.content_key FROM report_type_content t JOIN content_item c USING (content_id) WHERE t.type_id = ?', [$type['type_id']]), 'content_key');
    if ($purpose === 'evaluator') $content = array_diff($content, ['personal']);   // outside readers never get names
    return save_run($uid, $type, ['content' => $content, 'sections' => $sections, 'format' => $format, 'purpose' => $purpose, 'scope' => $scope, 'label' => $label,
        'from' => $days ? date('Y-m-d', strtotime('-' . ($days - 1) . ' days')) : null, 'to' => date('Y-m-d')]);
}

function report_scopes(): array
{
    return ['batch' => rows('SELECT batch_id id, batch_code label FROM batch ORDER BY batch_code DESC'), 'bin' => rows('SELECT bin_id id, bin_code label FROM bin ORDER BY bin_code')];
}

function decide_request(int $uid, array $in): string
{
    return in_transaction(function (PDO $pdo) use ($uid, $in) {
        $r = rows("SELECT r.*, t.type_key FROM export_request r JOIN report_type t USING (type_id) WHERE r.request_id = ? FOR UPDATE", [(int) ($in['id'] ?? 0)])[0]
            ?? throw new ApiError('Request not found.', 404);
        if ($r['status'] !== 'pending') throw new ApiError('Someone already decided this request.', 409);
        $approve = ($in['decision'] ?? '') === 'approved';
        $remarks = mb_substr(trim((string) ($in['remarks'] ?? '')), 0, 255);
        if (!$approve && (($in['decision'] ?? '') !== 'rejected' || $remarks === '')) throw new ApiError('Give a reason for rejecting.');
        if ($approve) {
            $hours = (int) ($in['hours'] ?? 24);
            if (!in_array($hours, [1, 24, 168], true)) throw new ApiError('Pick when the link expires.');
            $content = array_column(rows('SELECT c.content_key FROM export_request_content e JOIN content_item c USING (content_id) WHERE e.request_id = ? AND e.is_included = 1', [$r['request_id']]), 'content_key');
            save_run($uid, report_type($r['type_key']), ['content' => $content, 'sections' => ['summary', 'tables'], 'format' => $r['file_format'], 'purpose' => 'internal',
                'scope' => $r['scope_id'] ? (int) $r['scope_id'] : null, 'label' => $r['scope_label'], 'from' => $r['date_from'], 'to' => $r['date_to'], 'request' => $r['request_id'], 'hours' => $hours]);
        }
        $pdo->prepare('UPDATE export_request SET status = ?, decided_by = ?, decided_at = NOW(), remarks = ? WHERE request_id = ?')
            ->execute([$approve ? 'approved' : 'rejected', $uid, $remarks ?: null, $r['request_id']]);
        return $r['request_code'] . ($approve ? ' approved.' : ' rejected.');
    });
}

function reports_state(array $f): array
{
    $status = "IF(r.status='approved' AND x.expires_at<=NOW(),'expired',r.status)";
    $from = 'FROM export_request r JOIN report_type t USING (type_id) JOIN v_user_name n ON n.credential_id=r.requester_id LEFT JOIN report_run x ON x.request_id=r.request_id';
    $cols = "r.request_id id, r.request_code code, n.full_name requester, t.type_name type, t.module_name module, r.scope_label scope, r.file_format format, r.requested_at at, $status status, r.reason, r.remarks, x.run_id run, x.expires_at expires";
    $where = ['1']; $p = [];
    if ($f['q'] !== '')      { $where[] = 'r.request_code LIKE ?'; $p[] = '%' . $f['q'] . '%'; }
    if ($f['days'] > 0)      { $where[] = 'r.requested_at >= NOW() - INTERVAL ? DAY'; $p[] = $f['days']; }
    if ($f['type'] !== '')   { $where[] = 't.type_key = ?'; $p[] = $f['type']; }
    if ($f['by'] > 0)        { $where[] = 'r.requester_id = ?'; $p[] = $f['by']; }
    if ($f['status'] !== '') { $where[] = "$status = ?"; $p[] = $f['status']; }
    $w = ' WHERE ' . implode(' AND ', $where);
    $total = (int) rows("SELECT COUNT(*) c $from$w", $p)[0]['c'];
    $page = min(max(1, $f['page']), max(1, (int) ceil($total / REPORT_PAGE)));
    $list = rows("SELECT $cols $from$w ORDER BY r.requested_at DESC, r.request_id DESC LIMIT " . REPORT_PAGE . ' OFFSET ' . (($page - 1) * REPORT_PAGE), $p);

    $sel = $f['sel'] ? (rows("SELECT $cols $from WHERE r.request_id = ?", [$f['sel']])[0] ?? null) : ($list[0] ?? null);
    if ($sel) $sel['content'] = rows('SELECT c.content_name name, e.is_included inc FROM export_request_content e JOIN content_item c USING (content_id) WHERE e.request_id = ? ORDER BY c.content_id', [$sel['id']]);

    $runs = rows("SELECT x.run_id id, t.type_name type, x.scope_label scope, x.file_format format, x.created_at at, x.file_name, x.expires_at > NOW() live FROM report_run x JOIN report_type t USING (type_id) WHERE x.request_id IS NULL ORDER BY x.run_id DESC LIMIT 4");
    foreach ($runs as &$run) { $run['live'] = $run['live'] && is_file(REPORT_DIR . $run['file_name']); unset($run['file_name']); }
    unset($run);

    $events = "SELECT x.created_at at, IF(x.request_id IS NULL,'Generated','Export prepared') action, x.created_by who, CONCAT(t.type_name,' - ',x.scope_label) detail FROM report_run x JOIN report_type t USING (type_id)
        UNION ALL SELECT d.downloaded_at, 'Downloaded', d.downloaded_by, CONCAT(t.type_name,' - ',x.scope_label) FROM report_download d JOIN report_run x USING (run_id) JOIN report_type t USING (type_id)
        UNION ALL SELECT requested_at, 'Requested', requester_id, request_code FROM export_request
        UNION ALL SELECT decided_at, IF(status='approved','Approved','Rejected'), decided_by, request_code FROM export_request WHERE decided_at IS NOT NULL";

    return [
        'types' => rows('SELECT type_key `key`, type_name name, summary, scope_kind scope, is_available available FROM report_type ORDER BY type_id'),
        'scopes' => report_scopes(),
        'pending' => rows("SELECT $cols $from WHERE r.status='pending' ORDER BY r.requested_at DESC"),
        'recent' => $runs,
        'stats' => rows("SELECT COALESCE(SUM(r.status='pending'),0) pending, MIN(IF(r.status='pending',r.requested_at,NULL)) oldest,
            COALESCE(SUM(r.status='approved' AND r.decided_at >= NOW() - INTERVAL 30 DAY),0) approved, COALESCE(SUM(r.status='approved' AND r.decided_at >= NOW() - INTERVAL 30 DAY AND x.expires_at<=NOW()),0) expired,
            COALESCE(SUM(r.status='rejected'),0) rejected, MAX(IF(r.status='rejected',r.decided_at,NULL)) last_rejected, COALESCE(SUM(x.expires_at>NOW()),0) live
            FROM export_request r LEFT JOIN report_run x USING (request_id)")[0],
        'requesters' => rows('SELECT DISTINCT r.requester_id id, n.full_name label FROM export_request r JOIN v_user_name n ON n.credential_id=r.requester_id'),
        'list' => $list, 'total' => $total, 'page' => $page, 'size' => REPORT_PAGE, 'selected' => $sel,
        'logs' => rows("SELECT e.at, e.action, n.full_name who, e.detail FROM ($events) e JOIN v_user_name n ON n.credential_id=e.who ORDER BY e.at DESC LIMIT 100"),
    ];
}
