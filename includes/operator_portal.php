<?php
declare(strict_types=1);

/**
 * Operator portal pages: team inbox, activity log, bin status, and the queries behind Bin Monitoring, Batch Records,
 * Testing Records, Logistics, Pickup history and Notifications. Logic that changes data is in operator.php and tests.php.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bins.php';
require_once __DIR__ . '/codes.php';

/** Batch stage names in order, from the batch_stage table (read once per request). @return string[] */
function batch_stages(): array
{
    static $stages = null;
    return $stages ??= db()->query('SELECT stage_name FROM batch_stage ORDER BY stage_no')->fetchAll(PDO::FETCH_COLUMN);
}

/** The hub and the approved pilot recipients, from the recipient table. @return array{hub: string, pilot: string[]} */
function recipients_list(): array
{
    $rows = db()->query("SELECT recipient_name, recipient_type FROM recipient WHERE is_active = 1 ORDER BY recipient_id")->fetchAll();
    return [
        'hub'   => (string) (current(array_filter($rows, fn ($r) => $r['recipient_type'] === 'hub'))['recipient_name'] ?? 'Processing hub'),
        'pilot' => array_values(array_column(array_filter($rows, fn ($r) => $r['recipient_type'] === 'pilot'), 'recipient_name')),
    ];
}

/* ---------- Small formatters ---------- */

function fmt_day(?string $sql): string  { return $sql ? date('M j', strtotime($sql)) : '—'; }
function fmt_when(?string $sql): string { return $sql ? date('M j • g:i A', strtotime($sql)) : '—'; }
function fmt_time(?string $sql): string { return $sql ? date('g:i A', strtotime($sql)) : ''; }
function fmt_num(float $n, int $d = 1): string { return number_format($n, $d); }
function fmt_trim(float $n, int $d = 2): string { return rtrim(rtrim(number_format($n, $d), '0'), '.'); }

/** "Today", "Yesterday" or a date, for grouping lists. */
function day_group(string $sql): string
{
    $d = date('Y-m-d', strtotime($sql));
    return $d === date('Y-m-d') ? 'Today' : ($d === date('Y-m-d', strtotime('-1 day')) ? 'Yesterday' : date('M j', strtotime($sql)));
}

/* ---------- Team inbox and activity log ---------- */

/** Adds an alert to the shared inbox. $ref makes it happen once: the same ref is ignored the second time. */
function notify_team(string $kind, string $title, string $body, string $ref): void
{
    db()->prepare('INSERT IGNORE INTO team_notification (kind, title, body, ref, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$kind, $title, $body, $ref, now_sql()]);
}

function log_activity(int $operatorId, string $kind, string $title, string $detail): void
{
    if ($operatorId < 1) {
        return;
    }
    // Only operators have an activity log; an admin acting on the same records is skipped (no operator_accounts row).
    db()->prepare('INSERT INTO operator_activity (operator_id, kind, title, detail, created_at) SELECT credential_id, ?, ?, ?, ? FROM operator_accounts WHERE credential_id = ?')
        ->execute([$kind, $title, $detail, now_sql(), $operatorId]);
}

/** One alert for each time a bin fills up (the cycle ends when it is emptied), so a full bin is announced once. */
function sync_bin_alerts(): void
{
    $pdo = db();
    foreach (bins_overview() as $b) {
        if ($b['health'] !== 'near_capacity') {
            continue;
        }
        $s = $pdo->prepare("SELECT COALESCE(MAX(pickup_id), 0) FROM pickup_request WHERE pickup_bin_id = ? AND pickup_status = 'collected'");
        $s->execute([$b['bin_id']]);
        notify_team('bins', $b['code'] . ' reached the pickup threshold', $b['location'] . ' needs a pickup.', 'bin-full:' . $b['code'] . ':' . (int) $s->fetchColumn());
    }
}

function unread_count(int $operatorId): int
{
    $s = db()->prepare('SELECT COUNT(*) FROM team_notification n LEFT JOIN team_notification_read r ON r.notification_id = n.notification_id AND r.operator_id = ? WHERE r.notification_id IS NULL');
    $s->execute([$operatorId]);
    return (int) $s->fetchColumn();
}

function team_notifications(int $operatorId, string $kind = 'all', int $limit = 60): array
{
    $sql = 'SELECT n.*, (r.notification_id IS NOT NULL) AS is_read FROM team_notification n
              LEFT JOIN team_notification_read r ON r.notification_id = n.notification_id AND r.operator_id = ?';
    $args = [$operatorId];
    if ($kind !== 'all') {
        $sql .= ' WHERE n.kind = ?';
        $args[] = $kind;
    }
    $s = db()->prepare($sql . ' ORDER BY n.created_at DESC, n.notification_id DESC LIMIT ' . (int) $limit);
    $s->execute($args);
    return $s->fetchAll();
}

function mark_notifications_read(int $operatorId, int $id = 0): string
{
    $sql = 'INSERT IGNORE INTO team_notification_read (notification_id, operator_id, read_at) SELECT n.notification_id, ?, ? FROM team_notification n';
    $args = [$operatorId, now_sql()];
    if ($id > 0) {
        $sql .= ' WHERE n.notification_id = ?';
        $args[] = $id;
    }
    db()->prepare($sql)->execute($args);
    return $id > 0 ? 'Marked as read.' : 'All notifications marked as read.';
}

/* ---------- Bins ---------- */

/** All bins with the numbers the pages need. Weights are kg (litres x 0.915, the generated column in the database). */
function bins_overview(): array
{
    $rows = db()->query(
        'SELECT b.bin_id, b.bin_code, b.bin_status, b.bin_marked_full, b.bin_capacity, b.bin_current_volume, b.bin_current_weight,
                b.bin_current_moisture, b.bin_temperature, l.location_name
           FROM bin b JOIN location l ON l.location_id = b.location_id ORDER BY b.bin_code'
    )->fetchAll();
    return array_map(function ($r) {
        $cap  = (float) $r['bin_capacity'];
        $vol  = (float) $r['bin_current_volume'];
        $fill = fill_percent($vol, $cap);
        $health = bin_health($r['bin_status'], (int) $r['bin_marked_full'] ? max($fill, 100) : $fill);
        $labels = ['near_capacity' => 'Needs pickup', 'offline' => 'Offline', 'maintenance' => 'Maintenance', 'optimal' => 'Online'];
        return [
            'bin_id'       => (int) $r['bin_id'],
            'code'         => $r['bin_code'],
            'location'     => $r['location_name'],
            'status'       => $r['bin_status'],
            'marked_full'  => (bool) $r['bin_marked_full'],
            'capacity_l'   => $cap,
            'volume_l'     => $vol,
            'weight_kg'    => (float) $r['bin_current_weight'],
            'capacity_kg'  => round($cap * LITERS_TO_KG, 1),
            'left_kg'      => round(max(0.0, $cap - $vol) * LITERS_TO_KG, 1),
            'fill_pct'     => $fill,
            'temp_c'       => (float) $r['bin_temperature'],
            'water_pct'    => (float) $r['bin_current_moisture'],
            'health'       => $health['key'],
            'health_label' => $labels[$health['key']],
        ];
    }, $rows);
}

function pill_class_for_health(string $health): string
{
    return $health === 'near_capacity' ? 'warn' : ($health === 'optimal' ? '' : 'bad');
}

/** Active / Full / Maintenance / Offline. Active and Full clear a maintenance or offline status. */
function set_bin_status(int $operatorId, string $binCode, string $choice): string
{
    $map = ['active' => ['online', 0], 'full' => ['online', 1], 'maintenance' => ['maintenance', 0], 'offline' => ['offline', 0]];
    if (!isset($map[$choice])) {
        throw new ApiError('Choose a status.', 422);
    }
    $s = db()->prepare('UPDATE bin SET bin_status = ?, bin_marked_full = ? WHERE bin_code = ?');
    $s->execute([$map[$choice][0], $map[$choice][1], $binCode]);
    $chk = db()->prepare('SELECT COUNT(*) FROM bin WHERE bin_code = ?');
    $chk->execute([$binCode]);
    if (!(int) $chk->fetchColumn()) {
        throw new ApiError('Bin not found.', 404);
    }
    return $binCode . ' set to ' . ucfirst($choice) . '.';
}

/** Oil added to a bin today, as running kilograms: the "weight today" chart. [[time, kg], ...] */
function bin_today_series(int $binId): array
{
    $s = db()->prepare('SELECT deposited_at, deposit_weight FROM deposit WHERE bin_id = ? AND deposited_at >= ? ORDER BY deposited_at, deposit_id');
    $s->execute([$binId, date('Y-m-d 00:00:00')]);
    $sum = 0.0;
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $sum += (float) $r['deposit_weight'];
        $out[] = [fmt_time($r['deposited_at']), round($sum, 1)];
    }
    return $out;
}

/* ---------- Batches ---------- */

function batch_test_label(?array $t): string
{
    if (!$t) {
        return 'Not started';
    }
    if ($t['stage'] === 'feedstock') {
        return $t['outcome'] === 'pending' ? 'FFA pending' : 'FFA ' . fmt_trim((float) $t['ffa_pct']) . '%';
    }
    if ($t['stage'] === 'b100') {
        return $t['outcome'] === 'pass' ? 'B100 passed' : 'B100 failed';
    }
    return $t['outcome'] === 'pass' ? 'B' . (int) $t['blend_target'] . ' verified' : 'Blend out of range';
}

/** @return array<int, array> batches, newest first, with source bins and the latest test label */
function batches_list(string $filter = 'all'): array
{
    $pdo = db();
    $rows = $pdo->query('SELECT batch_id, batch_code, liters, stage, created_at, updated_at FROM batch ORDER BY batch_id DESC')->fetchAll();
    $src = [];
    foreach ($pdo->query('SELECT s.batch_id, b.bin_code FROM v_batch_source s JOIN bin b ON b.bin_id = s.bin_id ORDER BY b.bin_code')->fetchAll() as $r) {
        $src[(int) $r['batch_id']][] = $r['bin_code'];
    }
    $last = [];
    foreach ($pdo->query('SELECT t.* FROM v_test_detail t JOIN (SELECT batch_id, MAX(test_id) m FROM test_result GROUP BY batch_id) x ON x.m = t.test_id')->fetchAll() as $t) {
        $last[(int) $t['batch_id']] = $t;
    }
    $released = count(batch_stages()) - 1;
    $out = [];
    foreach ($rows as $r) {
        $id = (int) $r['batch_id'];
        $isReleased = (int) $r['stage'] === $released;
        if ($filter === 'active' && $isReleased) { continue; }
        if ($filter === 'released' && !$isReleased) { continue; }
        $out[] = [
            'id' => $id, 'code' => $r['batch_code'], 'liters' => (float) $r['liters'], 'stage' => (int) $r['stage'],
            'stage_name' => batch_stages()[(int) $r['stage']], 'created_at' => $r['created_at'], 'updated_at' => $r['updated_at'],
            'bins' => $src[$id] ?? [], 'test_label' => batch_test_label($last[$id] ?? null), 'released' => $isReleased,
        ];
    }
    return $out;
}

function pipeline_counts(): array
{
    $counts = array_fill(0, count(batch_stages()), 0);
    foreach (db()->query('SELECT stage, COUNT(*) c FROM batch GROUP BY stage')->fetchAll() as $r) {
        $counts[(int) $r['stage']] = (int) $r['c'];
    }
    return $counts;
}

function find_batch(string $code): ?array
{
    $s = db()->prepare('SELECT * FROM batch WHERE batch_code = ?');
    $s->execute([$code]);
    return $s->fetch() ?: null;
}

/** Every stage a batch has reached and when (batch_stage_log): stage_no => ['at' => datetime, 'who' => name]. */
function batch_stage_history(int $batchId): array
{
    $s = db()->prepare(
        "SELECT g.stage_no, g.entered_at, COALESCE(CONCAT(oa.first_name, ' ', oa.last_name), CONCAT(aa.first_name, ' ', aa.last_name)) AS who
           FROM batch_stage_log g
           LEFT JOIN operator_accounts oa ON oa.credential_id = g.entered_by LEFT JOIN admin_accounts aa ON aa.credential_id = g.entered_by
          WHERE g.batch_id = ? ORDER BY g.stage_no"
    );
    $s->execute([$batchId]);
    $out = [];
    foreach ($s->fetchAll() as $r) {
        $out[(int) $r['stage_no']] = ['at' => $r['entered_at'], 'who' => $r['who']];
    }
    return $out;
}

/** Records that a batch entered a stage (batch_stage_log). A stage is logged once; repeating it changes nothing. */
function log_batch_stage(int $batchId, int $stage, ?int $userId): void
{
    db()->prepare('INSERT IGNORE INTO batch_stage_log (batch_id, stage_no, entered_at, entered_by) VALUES (?, ?, ?, ?)')
        ->execute([$batchId, $stage, now_sql(), $userId ?: null]);
}

/**
 * Collected oil that is not in a batch yet, per pickup: what the pickup took out minus what batch_pickup already gave to batches.
 * @return array<int, array{pickup_id:int, bin_id:int, bin_code:string, location_name:string, remaining:float}>
 */
function unbatched_pickups(bool $lock = false, array $binCodes = []): array
{
    $sql = "SELECT p.pickup_id, b.bin_id, b.bin_code, l.location_name, p.pickup_collected_volume - COALESCE(u.used, 0) AS remaining
              FROM pickup_request p
              JOIN bin b ON b.bin_id = p.pickup_bin_id JOIN location l ON l.location_id = b.location_id
              LEFT JOIN (SELECT pickup_id, SUM(liters) AS used FROM batch_pickup GROUP BY pickup_id) u ON u.pickup_id = p.pickup_id
             WHERE p.pickup_status = 'collected' AND p.pickup_collected_volume - COALESCE(u.used, 0) > 0.004";
    if ($binCodes) {
        $sql .= ' AND b.bin_code IN (' . implode(',', array_fill(0, count($binCodes), '?')) . ')';
    }
    $s = db()->prepare($sql . ' ORDER BY b.bin_code, p.pickup_id' . ($lock ? ' FOR UPDATE' : ''));
    $s->execute($binCodes);
    return array_map(fn ($r) => ['pickup_id' => (int) $r['pickup_id'], 'bin_id' => (int) $r['bin_id'], 'bin_code' => $r['bin_code'],
                                 'location_name' => $r['location_name'], 'remaining' => round((float) $r['remaining'], 2)], $s->fetchAll());
}

/** Bins that have collected oil which is not in a batch yet: the choices on the New batch form. */
function bins_with_unbatched_oil(): array
{
    $out = [];
    foreach (unbatched_pickups() as $p) {
        $out[$p['bin_code']] ??= ['bin_code' => $p['bin_code'], 'location_name' => $p['location_name'], 'liters' => 0.0];
        $out[$p['bin_code']]['liters'] = round($out[$p['bin_code']]['liters'] + $p['remaining'], 1);
    }
    return array_values($out);
}

/* ---------- Tests ---------- */

function tests_list(string $filter = 'all'): array
{
    $sql = 'SELECT t.*, b.batch_code, b.stage AS batch_stage FROM v_test_detail t JOIN batch b ON b.batch_id = t.batch_id';
    $args = [];
    if (isset(TEST_STAGES[$filter])) {
        $sql .= ' WHERE t.stage = ?';
        $args[] = $filter;
    }
    $s = db()->prepare($sql . ' ORDER BY t.test_id DESC');
    $s->execute($args);
    return $s->fetchAll();
}

function find_test(string $code): ?array
{
    $s = db()->prepare('SELECT t.*, b.batch_code, b.liters AS batch_liters, b.stage AS batch_stage, b.created_at AS batch_created, o.first_name, o.last_name
                          FROM v_test_detail t JOIN batch b ON b.batch_id = t.batch_id LEFT JOIN operator_accounts o ON o.credential_id = t.entered_by
                         WHERE t.test_code = ?');
    $s->execute([$code]);
    return $s->fetch() ?: null;
}

/* ---------- Deliveries ---------- */

function order_route(array $d): string
{
    if ($d['order_type'] === 'inbound') {
        return ($d['bin_location'] ?? 'Collection site') . ' to hub';
    }
    return 'Hub to ' . strtolower($d['destination']);
}

/**
 * The delivery order SELECT shared by the operator pages, the dashboard and the admin Logistics page.
 * What an order carries comes from the associative tables: bins from delivery_bin, batches from delivery_batch.
 * bin_code / batch_code / bin_location are comma lists (an order can carry several), liters is the sum of its lines.
 */
function order_select_sql(): string
{
    return "SELECT d.*, r.recipient_name AS destination, t.liters,
                   (SELECT GROUP_CONCAT(b.bin_code ORDER BY b.bin_code SEPARATOR ', ')
                      FROM delivery_bin x JOIN bin b ON b.bin_id = x.bin_id WHERE x.delivery_id = d.delivery_id) AS bin_code,
                   (SELECT GROUP_CONCAT(DISTINCT l.location_name ORDER BY l.location_name SEPARATOR ', ')
                      FROM delivery_bin x JOIN bin b ON b.bin_id = x.bin_id JOIN location l ON l.location_id = b.location_id WHERE x.delivery_id = d.delivery_id) AS bin_location,
                   (SELECT GROUP_CONCAT(ba.batch_code ORDER BY ba.batch_code SEPARATOR ', ')
                      FROM delivery_batch x JOIN batch ba ON ba.batch_id = x.batch_id WHERE x.delivery_id = d.delivery_id) AS batch_code,
                   c.access_level AS creator_role,
                   COALESCE(CONCAT(oa.first_name, ' ', oa.last_name), CONCAT(aa.first_name, ' ', aa.last_name)) AS creator_name
              FROM delivery_order d
              JOIN recipient r ON r.recipient_id = d.recipient_id
              JOIN v_delivery_total t ON t.delivery_id = d.delivery_id
              LEFT JOIN user_credentials c ON c.credential_id = d.created_by
              LEFT JOIN operator_accounts oa ON oa.credential_id = d.created_by LEFT JOIN admin_accounts aa ON aa.credential_id = d.created_by";
}

function orders_list(string $filter = 'all'): array
{
    $sql  = order_select_sql();
    $args = [];
    if ($filter === 'inbound' || $filter === 'outbound') {
        $sql .= ' WHERE d.order_type = ?';
        $args[] = $filter;
    }
    $s = db()->prepare($sql . ' ORDER BY d.scheduled_date DESC, d.delivery_id DESC');
    $s->execute($args);
    return array_map(fn ($d) => $d + ['route' => order_route($d), 'ref' => $d['bin_code'] ?? $d['batch_code'] ?? '—'], $s->fetchAll());
}

/** The batches an order carries (delivery_batch), with the litres each one has on that order. */
function order_batches(int $deliveryId): array
{
    $s = db()->prepare('SELECT ba.batch_code, ba.stage, x.liters FROM delivery_batch x JOIN batch ba ON ba.batch_id = x.batch_id WHERE x.delivery_id = ? ORDER BY ba.batch_code');
    $s->execute([$deliveryId]);
    return $s->fetchAll();
}

/** The bins an order collects from (delivery_bin), with the litres taken from each. */
function order_bins(int $deliveryId): array
{
    $s = db()->prepare('SELECT b.bin_code, l.location_name, x.liters FROM delivery_bin x JOIN bin b ON b.bin_id = x.bin_id JOIN location l ON l.location_id = b.location_id WHERE x.delivery_id = ? ORDER BY b.bin_code');
    $s->execute([$deliveryId]);
    return $s->fetchAll();
}

function find_order(string $code): ?array
{
    foreach (orders_list() as $d) {
        if ($d['delivery_code'] === $code) {
            return $d;
        }
    }
    return null;
}

const ORDER_STATUS = ['scheduled' => ['Scheduled', 'warn'], 'in_transit' => ['In transit', ''], 'delivered' => ['Delivered', '']];

/* ---------- Pickups and activity ---------- */

function pickups_list(string $binCode = 'all'): array
{
    $sql = "SELECT p.pickup_code, b.bin_code, l.location_name, p.pickup_collected_time, p.pickup_note,
                   p.pickup_collected_weight AS kg,
                   (SELECT GROUP_CONCAT(ba.batch_code ORDER BY ba.batch_code SEPARATOR ', ') FROM batch_pickup bp JOIN batch ba ON ba.batch_id = bp.batch_id WHERE bp.pickup_id = p.pickup_id) AS batch_code
              FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id JOIN location l ON l.location_id = b.location_id
              WHERE p.pickup_status = 'collected'";
    $args = [];
    if ($binCode !== 'all') {
        $sql .= ' AND b.bin_code = ?';
        $args[] = $binCode;
    }
    $s = db()->prepare($sql . ' ORDER BY p.pickup_collected_time DESC, p.pickup_id DESC');
    $s->execute($args);
    return $s->fetchAll();
}

function activity_list(int $operatorId, string $kind = 'all'): array
{
    $sql = 'SELECT * FROM operator_activity WHERE operator_id = ?';
    $args = [$operatorId];
    if ($kind !== 'all') {
        $sql .= ' AND kind = ?';
        $args[] = $kind;
    }
    $s = db()->prepare($sql . ' ORDER BY created_at DESC, activity_id DESC LIMIT 100');
    $s->execute($args);
    return $s->fetchAll();
}

function activity_week_counts(int $operatorId): array
{
    $s = db()->prepare('SELECT kind, COUNT(*) c FROM operator_activity WHERE operator_id = ? AND created_at >= ? GROUP BY kind');
    $s->execute([$operatorId, date('Y-m-d 00:00:00', strtotime('monday this week'))]);
    $out = ['pickups' => 0, 'batches' => 0, 'tests' => 0, 'orders' => 0];
    foreach ($s->fetchAll() as $r) {
        $out[$r['kind']] = (int) $r['c'];
    }
    return $out;
}
