<?php
declare(strict_types=1);

/**
 * Operator portal pages: team inbox, activity log, bin status, and the queries behind Bin Monitoring, Batch Records,
 * Testing Records, Logistics, Pickup history and Notifications. Logic that changes data is in operator.php and testing.php.
 */

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/bins.php';
require_once __DIR__ . '/codes.php';
require_once __DIR__ . '/testing.php';

/** Batch stage names in order, from the batch_stage table (read once per request). @return string[] */
function batch_stages(): array
{
    static $stages = null;
    return $stages ??= db()->query('SELECT stage_name FROM batch_stage ORDER BY stage_no')->fetchAll(PDO::FETCH_COLUMN);
}

/** The approved pilot recipients of deliveries, from the recipient table. @return array{pilot: string[]} */
function recipients_list(): array
{
    return ['pilot' => db()->query('SELECT recipient_name FROM recipient WHERE is_active = 1 ORDER BY recipient_id')->fetchAll(PDO::FETCH_COLUMN)];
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

/** "5 tests • 2 failing" for the Batch Records table. */
function batch_test_label(int $tests, int $failing): string
{
    if ($tests === 0) {
        return 'No tests yet';
    }
    return $tests . ' test' . ($tests === 1 ? '' : 's') . ($failing ? ' • ' . $failing . ' failing' : ' • all passing');
}

/** @return array<int, array> batches, newest first, with source bins and the latest test label */
function batches_list(string $filter = 'all'): array
{
    $pdo = db();
    $rows = $pdo->query('SELECT batch_id, batch_code, liters, stage, created_at, updated_at FROM v_batch ORDER BY batch_id DESC')->fetchAll();
    $src = [];
    foreach ($pdo->query('SELECT s.batch_id, b.bin_code FROM v_batch_source s JOIN bin b ON b.bin_id = s.bin_id ORDER BY b.bin_code')->fetchAll() as $r) {
        $src[(int) $r['batch_id']][] = $r['bin_code'];
    }
    // Tests per batch, and how many of the latest results fail (a re-test replaces the earlier attempt).
    $counts = [];
    $status = test_status_sql('t');
    foreach ($pdo->query(
        "SELECT t.tested_batch_id AS batch_id, COUNT(*) AS n, SUM($status = 'fail') AS failing
           FROM v_test_record t
          WHERE NOT EXISTS (SELECT 1 FROM v_test_record x WHERE x.tested_batch_id = t.tested_batch_id AND x.test_category = t.test_category
                              AND x.biodiesel_blend <=> t.biodiesel_blend AND x.test_parameter = t.test_parameter AND x.test_id > t.test_id)
          GROUP BY t.tested_batch_id"
    )->fetchAll() as $r) {
        $counts[(int) $r['batch_id']] = [(int) $r['n'], (int) $r['failing']];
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
            'bins' => $src[$id] ?? [], 'test_label' => batch_test_label(...($counts[$id] ?? [0, 0])), 'released' => $isReleased,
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
    $s = db()->prepare('SELECT * FROM v_batch WHERE batch_code = ?');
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
 * What the New batch form needs: the code the next batch will get (only a preview, the real one is taken when it is saved),
 * today's date and the collected pickups that still have oil to put in a batch, newest first.
 */
function new_batch_form_data(): array
{
    $pdo = db();
    $s = $pdo->prepare("SELECT last_number FROM code_counters WHERE counter_key = 'UCO' AND year_code = ?");
    $s->execute([date('y')]);
    // Only pickups with oil left: collected volume minus what earlier batches already took (v_pickup_remaining).
    $pickups = array_map(fn ($r) => [
        'id'           => (int) $r['pickup_id'],
        'code'         => $r['pickup_code'],
        'bin_code'     => $r['bin_code'],
        'liters'       => (float) $r['collected'],
        'remaining'    => (float) $r['remaining'],
        'collected_at' => $r['pickup_collected_time'],
    ], $pdo->query(
        "SELECT p.pickup_id, p.pickup_code, p.pickup_collected_time, b.bin_code, r.collected, r.remaining
           FROM v_pickup_remaining r JOIN pickup_request p ON p.pickup_id = r.pickup_id JOIN bin b ON b.bin_id = p.pickup_bin_id
          WHERE r.remaining > 0 AND p.pickup_collected_time IS NOT NULL
          ORDER BY p.pickup_collected_time DESC, p.pickup_id DESC LIMIT 50"
    )->fetchAll());
    return [
        'pickups'         => $pickups,
        'next_batch_code' => sprintf('UCO-%s-%04d', date('y'), (int) $s->fetchColumn() + 1),
        'today'           => date('Y-m-d'),
    ];
}

/* ---------- Tests ---------- */

/** Test records, newest first, with the batch, who recorded each and how many remarks it has. $category: '' = all. */
function tests_list(string $category = ''): array
{
    $sql = 'SELECT t.*, b.batch_code, ' . test_status_sql('t') . " AS status,
                   (SELECT COUNT(*) FROM test_remark r WHERE r.test_id = t.test_id) AS remark_count
              FROM v_test_record t JOIN batch b ON b.batch_id = t.tested_batch_id";
    $args = [];
    if ($category !== '' && in_array($category, TEST_CATEGORIES, true)) {
        $sql .= ' WHERE t.test_category = ?';
        $args[] = $category;
    }
    $s = db()->prepare($sql . ' ORDER BY t.created_at DESC, t.test_id DESC');
    $s->execute($args);
    return $s->fetchAll();
}

function find_test(string $code): ?array
{
    $s = db()->prepare('SELECT t.*, b.batch_code, b.liters AS batch_liters, b.stage AS batch_stage, b.created_at AS batch_created, ' . test_status_sql('t') . " AS status,
                               COALESCE(CONCAT(o.first_name, ' ', o.last_name), CONCAT(a.first_name, ' ', a.last_name)) AS tested_by
                          FROM v_test_record t JOIN v_batch b ON b.batch_id = t.tested_batch_id
                          LEFT JOIN operator_accounts o ON o.credential_id = t.created_by LEFT JOIN admin_accounts a ON a.credential_id = t.created_by
                         WHERE t.test_code = ?");
    $s->execute([$code]);
    return $s->fetch() ?: null;
}

/** "1.45 %" from a DECIMAL string and its unit. */
function test_value(string $v, string $unit): string
{
    return trim_decimal($v) . ($unit !== '' ? ' ' . $unit : '');
}

/** "≤ 2 %" or "≥ 93 °C": the limit of a test record. */
function test_limit_text(array $t): string
{
    return ($t['limit_type'] === 'min' ? '≥ ' : '≤ ') . test_value($t['test_limit'], $t['limit_unit']);
}

/** The remarks on a test record, oldest first, with who wrote each. */
function test_remarks(int $testId): array
{
    $s = db()->prepare(
        "SELECT r.remark_id, r.body, r.created_at, u.access_level AS role,
                COALESCE(CONCAT(ad.first_name, ' ', ad.last_name), CONCAT(op.first_name, ' ', op.last_name), CONCAT(am.first_name, ' ', am.last_name), 'Unknown') AS author
           FROM test_remark r JOIN user_credentials u ON u.credential_id = r.author_id
           LEFT JOIN adviser_accounts ad ON ad.credential_id = r.author_id LEFT JOIN operator_accounts op ON op.credential_id = r.author_id LEFT JOIN admin_accounts am ON am.credential_id = r.author_id
          WHERE r.test_id = ? ORDER BY r.created_at, r.remark_id"
    );
    $s->execute([$testId]);
    return $s->fetchAll();
}

/* ---------- Deliveries ---------- */

function order_route(array $d): string
{
    return 'Hub to ' . strtolower($d['destination']);
}

/**
 * The delivery order SELECT shared by the operator pages, the dashboard and the admin Logistics page.
 * The batches an order carries come from delivery_batch: batch_code is a comma list, liters the sum of its lines.
 */
function order_select_sql(): string
{
    return "SELECT d.*, r.recipient_name AS destination, t.liters,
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
    if (in_array($filter, ['scheduled', 'in_transit', 'delivered'], true)) {
        $sql .= ' WHERE d.status = ?';
        $args[] = $filter;
    }
    $s = db()->prepare($sql . ' ORDER BY d.scheduled_date DESC, d.delivery_id DESC');
    $s->execute($args);
    return array_map(fn ($d) => $d + ['route' => order_route($d), 'ref' => $d['batch_code'] ?? '—'], $s->fetchAll());
}

/** The batches an order carries (delivery_batch), with the litres each one has on that order. */
function order_batches(int $deliveryId): array
{
    $s = db()->prepare('SELECT ba.batch_code, ba.stage, x.liters FROM delivery_batch x JOIN batch ba ON ba.batch_id = x.batch_id WHERE x.delivery_id = ? ORDER BY ba.batch_code');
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
                   (SELECT GROUP_CONCAT(ba.batch_code ORDER BY ba.batch_code SEPARATOR ', ') FROM batch_source bs JOIN batch ba ON ba.batch_id = bs.batch_id WHERE bs.pickup_id = p.pickup_id) AS batch_code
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

/** Codes of the bins that already have an open (scheduled or en route) pickup request. */
function open_pickup_bins(): array
{
    return db()->query("SELECT DISTINCT b.bin_code FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id WHERE p.pickup_status IN ('scheduled','en_route')")->fetchAll(PDO::FETCH_COLUMN);
}

/** Pickup status labels: [text, pill class]. "Late" is not a status, see pickup_requests(). */
const PICKUP_STATUS = ['scheduled' => ['Scheduled', 'warn'], 'en_route' => ['En route', ''], 'collected' => ['Collected', ''], 'cancelled' => ['Cancelled', 'muted']];

/**
 * Every pickup request, whatever its status, for the Logistics > Pickups view (pickups_list above is only the collected ones).
 * $status: 'all', 'open' (scheduled + en route), 'late', 'collected' or 'cancelled'.
 * is_late: still open after the planned time (no collection on or before it). It is worked out here from the dates and is
 * never stored, so rescheduling an open pickup stops it being late. collected_late: it was collected after the planned time.
 */
function pickup_requests(string $status = 'all'): array
{
    $now = now_sql();
    $sql = "SELECT p.pickup_code, p.pickup_status, p.pickup_priority, b.bin_code, l.location_name, p.pickup_requested_at, p.pickup_scheduled_time,
                   p.pickup_enroute_time, p.pickup_collected_time, p.pickup_collected_volume AS liters, p.pickup_load_volume AS load_liters,
                   (p.pickup_status IN ('scheduled','en_route') AND p.pickup_scheduled_time < ?) AS is_late,
                   (p.pickup_status = 'collected' AND p.pickup_collected_time > p.pickup_scheduled_time) AS collected_late,
                   (SELECT GROUP_CONCAT(ba.batch_code ORDER BY ba.batch_code SEPARATOR ', ') FROM batch_source bs JOIN batch ba ON ba.batch_id = bs.batch_id WHERE bs.pickup_id = p.pickup_id) AS batch_code
              FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id JOIN location l ON l.location_id = b.location_id";
    $args = [$now];
    if ($status === 'open') {
        $sql .= " WHERE p.pickup_status IN ('scheduled','en_route')";
    } elseif ($status === 'late') {
        $sql .= " WHERE p.pickup_status IN ('scheduled','en_route') AND p.pickup_scheduled_time < ?";
        $args[] = $now;
    } elseif (in_array($status, ['collected', 'cancelled'], true)) {
        $sql .= ' WHERE p.pickup_status = ?';
        $args[] = $status;
    }
    $s = db()->prepare($sql . " ORDER BY (p.pickup_status IN ('scheduled','en_route')) DESC, p.pickup_scheduled_time DESC, p.pickup_id DESC");
    $s->execute($args);
    return array_map(fn ($r) => $r + ['late' => (bool) ($r['is_late'] ?? false)], $s->fetchAll());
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
