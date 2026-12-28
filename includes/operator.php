<?php
declare(strict_types=1);

/** Operator portal: dashboard data, deposit verification, pickups, batches and deliveries. */

require_once __DIR__ . '/donor.php';
require_once __DIR__ . '/sensor.php';
require_once __DIR__ . '/testing.php';
require_once __DIR__ . '/operator_portal.php';

function operator_state(): array
{
    $pdo = db();

    sync_bin_alerts();
    $bins = array_map(fn ($b) => [
        'id'            => $b['code'],
        'location'      => $b['location'],
        'capacity_l'    => $b['capacity_l'],
        'volume_l'      => $b['volume_l'],
        'weight_kg'     => $b['weight_kg'],
        'fill_pct'      => $b['fill_pct'],
        'temperature_c' => $b['temp_c'],
        'moisture_pct'  => $b['water_pct'],
        'health'        => $b['health'],
        'health_label'  => $b['health_label'],
    ], bins_overview());

    $pending = pending_scans($pdo);

    $batches = array_map(fn ($r) => [
        'id'      => (int) $r['batch_id'],
        'code'    => $r['batch_code'],
        'liters'  => (float) $r['liters'],
        'stage'   => (int) $r['stage'],
        'updated_at' => $r['updated_at'],
    ], $pdo->query('SELECT batch_id, batch_code, liters, stage, updated_at FROM v_batch ORDER BY batch_id DESC')->fetchAll());

    $s = $pdo->prepare(order_select_sql() . ' WHERE d.status <> \'delivered\' OR d.delivered_at >= ? ORDER BY d.scheduled_date, d.delivery_id');
    $s->execute([date('Y-m-d 00:00:00')]);
    $deliveries = array_map(fn ($r) => [
        'id'          => (int) $r['delivery_id'],
        'code'        => $r['delivery_code'],
        'destination' => $r['destination'],
        'route'       => order_route($r),
        'liters'      => (float) $r['liters'],
        'status'      => $r['status'],
        'date'        => $r['scheduled_date'],
    ], $s->fetchAll());

    $failing = failing_tests(20);   // the latest result of each test that is outside its limit

    $s = $pdo->prepare("SELECT COUNT(*) FROM pickup_request WHERE pickup_status = 'collected' AND pickup_collected_time >= ?");
    $s->execute([date('Y-m-d 00:00:00')]);

    return [
        'bins'           => $bins,
        'pending'        => $pending,
        'batches'        => $batches,
        'stages'         => batch_stages(),
        'deliveries'     => $deliveries,
        'pickups_today'  => (int) $s->fetchColumn(),
        'tests_failing'  => array_map(fn ($t) => ['code' => $t['test_code'], 'batch' => $t['batch_code'], 'parameter' => $t['test_parameter']], $failing),
        'can_release'    => OPERATOR_CAN_RELEASE,
        'server_time'    => now_sql(),
    ] + new_batch_form_data();
}

/**
 * Donor scans waiting for review. Each one lists the deposits the bin's sensor detected around the scan,
 * so the operator can match the donor's scan with what was really poured.
 */
function pending_scans(PDO $pdo): array
{
    $rows = $pdo->query(
        "SELECT d.entry_id, d.entry_code, d.bin_id, b.bin_code, d.scanned_at, a.first_name, a.last_name, f.affiliation_name
           FROM donor_deposit d
           JOIN bin b ON b.bin_id = d.bin_id
           JOIN donor_accounts a ON a.credential_id = d.donor_id
           JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE d.status = 'pending'
          ORDER BY d.scanned_at, d.entry_id
          LIMIT 50"
    )->fetchAll();

    // Detections at the scanned bin close to the scan time, with whoever already claimed each one.
    $near = $pdo->prepare(
        'SELECT x.deposit_id, x.deposit_volume, x.deposited_at,
                e.entry_code AS taken_code, t.first_name AS taken_first, t.last_name AS taken_last
           FROM deposit x
           LEFT JOIN donor_deposit e ON e.deposit_id = x.deposit_id
           LEFT JOIN donor_accounts t ON t.credential_id = e.donor_id
          WHERE x.bin_id = ? AND x.deposited_at BETWEEN ? AND ?
          ORDER BY x.deposited_at, x.deposit_id'
    );

    $pending = [];
    foreach ($rows as $r) {
        $scan = new DateTimeImmutable($r['scanned_at']);
        $near->execute([
            (int) $r['bin_id'],
            $scan->modify('-' . DEPOSIT_MATCH_BEFORE_MIN . ' minutes')->format('Y-m-d H:i:s'),
            $scan->modify('+' . DEPOSIT_MATCH_AFTER_MIN . ' minutes')->format('Y-m-d H:i:s'),
        ]);

        $candidates = [];
        $suggested  = null;
        $bestScore  = null;
        foreach ($near->fetchAll() as $c) {
            $free   = $c['taken_code'] === null;
            $offset = (int) round(((new DateTimeImmutable($c['deposited_at']))->getTimestamp() - $scan->getTimestamp()) / 60);  // minutes after the scan
            $taken  = null;
            if (!$free) {
                $taken = $c['taken_code'] . ' (' . $c['taken_first'] . ' ' . $c['taken_last'] . ')';
            }
            $candidates[] = [
                'id'          => (int) $c['deposit_id'],
                'liters'      => (float) $c['deposit_volume'],
                'detected_at' => $c['deposited_at'],
                'offset_min'  => $offset,
                'free'        => $free,
                'taken_by'    => $taken,
            ];
            // Suggest the free detection closest after the scan (a pour follows the scan), else the closest before it.
            if ($free) {
                $score = $offset >= 0 ? $offset : 100000 + abs($offset);
                if ($bestScore === null || $score < $bestScore) {
                    $bestScore = $score;
                    $suggested = (int) $c['deposit_id'];
                }
            }
        }

        $pending[] = [
            'id'          => (int) $r['entry_id'],
            'code'        => $r['entry_code'],
            'donor'       => $r['first_name'] . ' ' . $r['last_name'],
            'affiliation' => $r['affiliation_name'],
            'bin_code'    => $r['bin_code'],
            'scanned_at'  => $r['scanned_at'],
            'candidates'  => $candidates,
            'suggested'   => $suggested,
        ];
    }
    return $pending;
}

/**
 * Verify a donor's scan by matching it with a deposit the sensor detected, or reject it.
 * The volume (and so the points) come from the detected deposit; the bin level already includes it, so it is not changed here.
 */
function review_deposit(int $operatorId, int $entryId, bool $approve, int $depositId): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $entryId, $approve, $depositId) {
        $s = $pdo->prepare('SELECT entry_code, donor_id, bin_id, status FROM donor_deposit WHERE entry_id = ? FOR UPDATE');
        $s->execute([$entryId]);
        $d = $s->fetch();
        if (!$d) {
            throw new ApiError('Deposit not found.', 404);
        }
        if ($d['status'] !== 'pending') {
            throw new ApiError('Someone already reviewed this deposit.', 409);
        }
        $code    = $d['entry_code'];
        $donorId = (int) $d['donor_id'];

        if (!$approve) {
            $pdo->prepare("UPDATE donor_deposit SET status = 'rejected', reviewed_at = ?, reviewed_by = ? WHERE entry_id = ?")
                ->execute([now_sql(), $operatorId, $entryId]);
            notify_donor($donorId, 'deposits', 'Deposit not verified', $code . ' could not be verified. Ask the BioLoop team for details.');
            return $code . ' rejected.';
        }

        if ($depositId < 1) {
            throw new ApiError('Select the detected deposit that matches this scan.', 422);
        }
        $s = $pdo->prepare('SELECT bin_id, deposit_volume FROM deposit WHERE deposit_id = ? FOR UPDATE');
        $s->execute([$depositId]);
        $dep = $s->fetch();
        if (!$dep) {
            throw new ApiError('That detected deposit no longer exists.', 404);
        }
        if ((int) $dep['bin_id'] !== (int) $d['bin_id']) {
            throw new ApiError('That detection is from a different bin than the one scanned.', 409);
        }
        $s = $pdo->prepare('SELECT 1 FROM donor_deposit WHERE deposit_id = ?');
        $s->execute([$depositId]);
        if ($s->fetchColumn()) {
            throw new ApiError('That detection is already linked to another scan. Choose a different one.', 409);
        }

        $liters = (float) $dep['deposit_volume'];
        $points = (int) round($liters * points_per_liter());

        $pdo->prepare(
            "UPDATE donor_deposit SET status = 'verified', deposit_id = ?, reviewed_at = ?, reviewed_by = ? WHERE entry_id = ?"
        )->execute([$depositId, now_sql(), $operatorId, $entryId]);

        $before = donor_balance($donorId);
        $pdo->prepare('INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$donorId, ledger_type('deposit'), $points, 'Deposit verified', $code, now_sql()]);
        notify_donor($donorId, 'points', "+{$points} BioPoints credited", sprintf('Your deposit %s (%.1f L) was verified.', $code, $liters));

        if (donor_alerts($donorId)['reward_reminders']) {
            $s = $pdo->prepare('SELECT reward_name, cost FROM reward WHERE is_active = 1 AND cost > ? AND cost <= ? ORDER BY cost DESC LIMIT 1');
            $s->execute([$before, $before + $points]);
            if ($r = $s->fetch()) {
                notify_donor($donorId, 'rewards', 'Reward available', sprintf('%s is ready to redeem (%d pts).', $r['reward_name'], $r['cost']));
            }
        }
        return sprintf('%s verified: %.1f L, %d BioPoints credited.', $code, $liters, $points);
    });
}

/**
 * Empties a bin. If the bin has an open pickup request (scheduled or en route) that request is completed;
 * otherwise a new pickup_request is recorded already collected. Either way it ends up in pickup_request.
 * $weightKg is what the operator weighed; blank means everything the bin holds (litres x 0.915).
 * $emptied: true (default) = the bin was emptied, its level goes to 0. false = a partial pickup: only the collected litres
 * leave the bin and the rest stays (level - collected). The pickup always records the litres actually collected.
 */
function log_pickup(int $operatorId, string $binCode, ?float $weightKg = null, string $note = '', string $pickupCode = '', bool $emptied = true): string
{
    $note = trim($note);
    if (mb_strlen($note) > 255) {
        throw new ApiError('The note can be up to 255 characters.', 422);
    }
    return in_transaction(function (PDO $pdo) use ($operatorId, $binCode, $weightKg, $note, $pickupCode, $emptied) {
        $targetId = 0;
        if ($pickupCode !== '') {   // completing one specific request (the row's Log pickup button): its bin decides the bin
            $q = $pdo->prepare("SELECT p.pickup_id, b.bin_code FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id WHERE p.pickup_code = ? AND p.pickup_status IN ('scheduled', 'en_route')");
            $q->execute([$pickupCode]);
            if (!($t = $q->fetch())) {
                throw new ApiError($pickupCode . ' is not an open pickup request.', 409);
            }
            $targetId = (int) $t['pickup_id'];
            $binCode  = $t['bin_code'];
        }
        $s = $pdo->prepare('SELECT bin_id, bin_current_volume, bin_capacity FROM bin WHERE bin_code = ? FOR UPDATE');
        $s->execute([$binCode]);
        $bin = $s->fetch();
        if (!$bin) {
            throw new ApiError('Bin not found.', 404);
        }
        $binId  = (int) $bin['bin_id'];
        $volume = (float) $bin['bin_current_volume'];
        if ($volume <= 0) {
            throw new ApiError($binCode . ' is already empty.', 409);
        }
        $maxKg = round((float) $bin['bin_capacity'] * LITERS_TO_KG, 2);
        if ($weightKg !== null && ($weightKg <= 0 || $weightKg > $maxKg)) {
            throw new ApiError("Collected weight must be more than 0 and at most {$maxKg} kg.", 422);
        }
        $holdsKg = round($volume * LITERS_TO_KG, 2);
        if (!$emptied && $weightKg !== null && $weightKg > $holdsKg + 0.01) {   // a partial pickup cannot take more than the bin holds
            throw new ApiError("{$binCode} holds only {$holdsKg} kg. Take less, or tick that the bin was emptied.", 422);
        }
        $kg = $weightKg !== null ? round($weightKg, 2) : round($volume * LITERS_TO_KG, 2);
        if ($weightKg !== null) {
            $volume = round($kg / LITERS_TO_KG, 2);   // keep litres and kg consistent: the batch uses litres
        }

        $now = now_sql();
        $s = $pdo->prepare(
            "SELECT pickup_id, pickup_code FROM pickup_request
              WHERE pickup_bin_id = ? AND pickup_status IN ('scheduled', 'en_route')" . ($targetId ? ' AND pickup_id = ' . $targetId : '') . "
              ORDER BY pickup_scheduled_time, pickup_id LIMIT 1 FOR UPDATE"
        );
        $s->execute([$binId]);
        $open = $s->fetch();

        if ($open) {
            $code = $open['pickup_code'];
            $pdo->prepare(
                "UPDATE pickup_request SET pickup_status = 'collected', pickup_collected_time = ?, pickup_collected_by = ?, pickup_collected_volume = ?,
                        pickup_note = ? WHERE pickup_id = ?"
            )->execute([$now, $operatorId, $volume, $note ?: null, (int) $open['pickup_id']]);
        } else {
            $code = sequence_code($pdo, 'PU', 4);
            $pdo->prepare(
                "INSERT INTO pickup_request (pickup_code, pickup_bin_id, pickup_requester_id, pickup_status, pickup_load_volume,
                                             pickup_requested_at, pickup_scheduled_time, pickup_collected_time, pickup_collected_by,
                                             pickup_collected_volume, pickup_note)
                 VALUES (?, ?, ?, 'collected', ?, ?, ?, ?, ?, ?, ?)"
            )->execute([$code, $binId, $operatorId, (float) $bin['bin_current_volume'], $now, $now, $now, $operatorId, $volume, $note ?: null]);
        }

        // Emptied: the level goes to 0. Partial: the collected litres leave and the rest stays in the bin. The manual "full" flag
        // is cleared once the level is back under the near-capacity mark.
        $left = $emptied ? 0.0 : max(0.0, round((float) $bin['bin_current_volume'] - $volume, 2));
        $pdo->prepare('UPDATE bin SET bin_current_volume = ?, bin_marked_full = IF(? / bin_capacity * 100 < ?, 0, bin_marked_full) WHERE bin_id = ?')
            ->execute([$left, $left, BIN_NEAR_CAPACITY_PCT, $binId]);
        log_activity($operatorId, 'pickups', 'Logged pickup ' . $code, sprintf('%s • %.1f kg%s', $binCode, $kg, $left > 0 ? sprintf(' (%.1f L left in the bin)', $left) : ''));
        return sprintf('%s logged: %.1f kg collected from %s.%s', $code, $kg, $binCode, $left > 0 ? sprintf(' %.1f L stays in the bin.', $left) : '');
    });
}

/**
 * Moves an OPEN pickup request along. $action: 'enroute' (scheduled -> en route), 'reschedule' (new planned time and,
 * optionally, priority) or 'cancel' (closes it). A pickup is "late" when it is still open after its planned time: that is
 * worked out from the dates (see pickup_requests), never stored, and rescheduling moves the planned time so it stops being late.
 * Admins and operators can all do this. Completing it is log_pickup (operators only: they collect the oil).
 */
function update_pickup(int $userId, string $code, string $action, array $in = []): string
{
    return in_transaction(function (PDO $pdo) use ($userId, $code, $action, $in) {
        $s = $pdo->prepare('SELECT p.pickup_id, p.pickup_status, p.pickup_scheduled_time, b.bin_code FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id WHERE p.pickup_code = ? FOR UPDATE');
        $s->execute([$code]);
        $p = $s->fetch();
        if (!$p) {
            throw new ApiError('Pickup not found.', 404);
        }
        if (!in_array($p['pickup_status'], ['scheduled', 'en_route'], true)) {
            throw new ApiError($code . ' is already ' . ($p['pickup_status'] === 'collected' ? 'collected' : 'closed') . '.', 409);
        }
        $id = (int) $p['pickup_id'];
        $now = now_sql();
        switch ($action) {
            case 'enroute':
                if ($p['pickup_status'] !== 'scheduled') {
                    throw new ApiError($code . ' is already on its way.', 409);
                }
                $pdo->prepare("UPDATE pickup_request SET pickup_status = 'en_route', pickup_enroute_time = ? WHERE pickup_id = ?")->execute([$now, $id]);
                $msg = $code . ' is on its way.'; $log = 'Marked en route';
                break;
            case 'reschedule':
                $raw = (string) ($in['scheduled_time'] ?? '');
                $dt  = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw);
                if (!$dt || $dt->format('Y-m-d\TH:i') !== $raw) {
                    throw new ApiError('Choose a valid date and time.', 422);
                }
                if ($dt < new DateTimeImmutable('-5 minutes')) {
                    throw new ApiError('The new time is in the past.', 422);
                }
                $priority = (string) ($in['priority'] ?? '');
                if ($priority !== '' && !in_array($priority, ['standard', 'high', 'urgent'], true)) {
                    throw new ApiError('Priority must be standard, high or urgent.', 422);
                }
                $pdo->prepare('UPDATE pickup_request SET pickup_scheduled_time = ?, pickup_priority = COALESCE(NULLIF(?, \'\'), pickup_priority) WHERE pickup_id = ?')
                    ->execute([$dt->format('Y-m-d H:i:s'), $priority, $id]);
                $msg = $code . ' rescheduled to ' . $dt->format('M j, g:i A') . '.'; $log = 'Rescheduled to ' . $dt->format('M j, g:i A');
                break;
            case 'cancel':
                $pdo->prepare("UPDATE pickup_request SET pickup_status = 'cancelled' WHERE pickup_id = ?")->execute([$id]);
                $msg = $code . ' cancelled.'; $log = 'Cancelled';
                break;
            default:
                throw new ApiError('Unknown pickup action.', 422);
        }
        notify_team('bins', $code . ' ' . strtolower($log), $p['bin_code'] . ' • ' . $msg, 'pickup-' . $action . ':' . $code . ':' . time());
        log_activity($userId, 'pickups', $log . ' ' . $code, $p['bin_code']);
        return $msg;
    });
}

/**
 * Creates a batch from one or more collected pickups (batch_source). $sources is a list of ['pickup_id' => n, 'liters' => x]:
 * how much of each pickup goes into the batch. The batch's starting UCO is the sum of those litres, and a pickup cannot give
 * more than it has left (collected volume minus what earlier batches took). $date is the day the oil was converted; it
 * becomes the batch's created_at, with the current time of day. The batch starts at Intake.
 */
function create_batch(int $operatorId, string $date, array $sources): string
{
    $take = [];   // pickup id => litres
    foreach ($sources as $src) {
        $pid = (int) ($src['pickup_id'] ?? 0);
        $lit = $src['liters'] ?? null;
        if ($pid <= 0 || !is_numeric($lit) || (float) $lit <= 0 || (float) $lit > 100000) {
            throw new ApiError('Enter the litres taken from each linked pickup.', 422);
        }
        if (isset($take[$pid])) {
            throw new ApiError('Each linked pickup can only be chosen once.', 422);
        }
        $take[$pid] = round((float) $lit, 2);
    }
    if (!$take || count($take) > 10) {
        throw new ApiError('Choose between 1 and 10 linked pickups.', 422);
    }
    $d = DateTime::createFromFormat('!Y-m-d', $date);
    if (!$d || $d->format('Y-m-d') !== $date) {
        throw new ApiError('Enter a valid conversion date.', 422);
    }
    if ($date > date('Y-m-d')) {
        throw new ApiError('The conversion date cannot be in the future.', 422);
    }
    return in_transaction(function (PDO $pdo) use ($operatorId, $date, $take) {
        $ids = array_keys($take);
        $in  = implode(',', array_fill(0, count($ids), '?'));
        // FOR UPDATE: two operators making batches from the same pickup at once must not both take the same oil.
        $s = $pdo->prepare("SELECT p.pickup_id, p.pickup_code, p.pickup_status, p.pickup_collected_time, p.pickup_collected_volume, b.bin_code
                              FROM pickup_request p JOIN bin b ON b.bin_id = p.pickup_bin_id WHERE p.pickup_id IN ($in) FOR UPDATE");
        $s->execute($ids);
        $found = [];
        foreach ($s->fetchAll() as $p) {
            $found[(int) $p['pickup_id']] = $p;
        }
        if (count($found) !== count($ids)) {
            throw new ApiError('One of the linked pickups no longer exists.', 422);
        }
        $u = $pdo->prepare("SELECT pickup_id, SUM(liters) FROM batch_source WHERE pickup_id IN ($in) GROUP BY pickup_id");
        $u->execute($ids);
        $used = $u->fetchAll(PDO::FETCH_KEY_PAIR);
        foreach ($take as $pid => $lit) {
            $p = $found[$pid];
            if ($p['pickup_status'] !== 'collected' || $p['pickup_collected_volume'] === null) {
                throw new ApiError($p['pickup_code'] . ' has not been collected yet.', 422);
            }
            if ($date < substr((string) $p['pickup_collected_time'], 0, 10)) {
                throw new ApiError('The conversion date cannot be before ' . $p['pickup_code'] . ' was collected.', 422);
            }
            $left = round((float) $p['pickup_collected_volume'] - (float) ($used[$pid] ?? 0), 2);
            if ($lit > $left + 0.0001) {
                throw new ApiError(sprintf('%s only has %s L left (%s L collected). Take %s L or less.', $p['pickup_code'],
                    rtrim(rtrim(number_format($left, 2, '.', ''), '0'), '.'), rtrim(rtrim(number_format((float) $p['pickup_collected_volume'], 2, '.', ''), '0'), '.'),
                    rtrim(rtrim(number_format($left, 2, '.', ''), '0'), '.')), 422);
            }
        }
        $liters = round(array_sum($take), 2);
        $now    = now_sql();
        $at     = $date . ' ' . date('H:i:s');
        $code   = sequence_code($pdo, 'UCO', 4);
        $pdo->prepare('INSERT INTO batch (batch_code, created_by, created_at, updated_at) VALUES (?, ?, ?, ?)')
            ->execute([$code, $operatorId, $at, $now]);
        $batchId = (int) $pdo->lastInsertId();
        $link = $pdo->prepare('INSERT INTO batch_source (batch_id, pickup_id, liters) VALUES (?, ?, ?)');
        foreach ($take as $pid => $lit) {
            $link->execute([$batchId, $pid, $lit]);
        }
        log_batch_stage($batchId, 0, $operatorId);
        $bins = implode(', ', array_unique(array_map(fn ($p) => $p['bin_code'], $found)));
        log_activity($operatorId, 'batches', 'Created ' . $code, sprintf('%s • %.1f L of UCO', $bins, $liters));
        notify_team('batches', $code . ' created', sprintf('%.1f L of used cooking oil is at intake.', $liters), 'batch-new:' . $code);
        return $code . ' created.';
    });
}

/** Moves a batch one stage forward. $expected stops a double click from skipping a stage. */
function advance_batch(int $batchId, int $expected, int $operatorId = 0): string
{
    return in_transaction(function (PDO $pdo) use ($batchId, $expected, $operatorId) {
        $s = $pdo->prepare('SELECT batch_code, stage FROM batch WHERE batch_id = ? FOR UPDATE');
        $s->execute([$batchId]);
        $b = $s->fetch();
        if (!$b) {
            throw new ApiError('Batch not found.', 404);
        }
        $stage = (int) $b['stage'];
        if ($stage !== $expected) {
            throw new ApiError('This batch was just updated. Check its stage and try again.', 409);
        }
        $last = count(batch_stages()) - 1;
        $held = $pdo->prepare('SELECT decision FROM batch_decision WHERE batch_id = ?');
        $held->execute([$batchId]);
        if ($why = $held->fetchColumn()) {
            throw new ApiError($b['batch_code'] . ' is ' . str_replace('_', ' ', $why) . '. The Admin must clear it first.', 409);
        }
        if ($stage >= $last) {
            throw new ApiError('This batch is already released.', 409);
        }
        if ($stage === $last - 1 && !OPERATOR_CAN_RELEASE) {
            throw new ApiError('The Admin gives final approval before a batch is marked Released.', 403);
        }
        $pdo->prepare('UPDATE batch SET stage = stage + 1, updated_at = ? WHERE batch_id = ?')->execute([now_sql(), $batchId]);
        log_batch_stage($batchId, $stage + 1, $operatorId);
        if ($operatorId) {
            log_activity($operatorId, 'batches', 'Moved ' . $b['batch_code'], 'To ' . batch_stages()[$stage + 1]);
        }
        return $b['batch_code'] . ' moved to ' . batch_stages()[$stage + 1] . '.';
    });
}

/** An operator (or an admin) records a lab result on a batch. See create_test_record() in testing.php for the fields. */
function save_test_record(int $userId, array $in): string
{
    $t = create_test_record($userId, $in);
    $failed = $t['status'] === 'fail';
    log_activity($userId, 'tests', 'Saved ' . $t['code'], sprintf('%s %s • linked to %s', $t['parameter'], $t['result'], $t['batch']));
    if ($failed) {
        notify_team('tests', $t['code'] . ': Fail', $t['batch'] . ' has a result outside its limit.', 'test-result:' . $t['code']);
    }
    return $t['code'] . ' saved and linked to ' . $t['batch'] . '.' . ($failed ? ' It is outside its limit.' : '');
}

/**
 * A delivery takes one or more Released batches to an approved pilot recipient (a delivery_batch line per batch).
 * Collecting oil from a bin is not a delivery, that is a pickup. $reference is a batch code or a list of them.
 */
function create_delivery(int $operatorId, string|array $reference, string $destination, string $date): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $reference, $destination, $date) {
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), (array) $reference))));
        if (!$codes) {
            throw new ApiError('Choose at least one released batch.', 422);
        }
        $lines = [];   // [batch id, litres]
        foreach ($codes as $c) {
            $s = $pdo->prepare('SELECT batch_id, batch_code, liters, stage FROM v_batch WHERE batch_code = ?');
            $s->execute([$c]);
            $batch = $s->fetch();
            if (!$batch) {
                throw new ApiError('Choose a batch.', 422);
            }
            if ((int) $batch['stage'] !== count(batch_stages()) - 1) {
                throw new ApiError($batch['batch_code'] . ' is not released yet. Only released batches can be delivered.', 409);
            }
            $lines[] = [(int) $batch['batch_id'], (float) $batch['liters']];
        }
        $q = $pdo->prepare('SELECT recipient_id, recipient_name FROM recipient WHERE recipient_name = ? AND is_active = 1');
        $q->execute([$destination]);
        if (!($rec = $q->fetch())) {
            throw new ApiError('Deliveries go only to approved pilot recipients.', 422);
        }

        $code = sequence_code($pdo, 'DEL', 4);
        $pdo->prepare('INSERT INTO delivery_order (delivery_code, recipient_id, scheduled_date, created_by, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$code, (int) $rec['recipient_id'], $date, $operatorId, now_sql()]);
        $deliveryId = (int) $pdo->lastInsertId();
        $link = $pdo->prepare('INSERT INTO delivery_batch (delivery_id, batch_id, liters) VALUES (?, ?, ?)');
        foreach ($lines as [$id, $l]) {
            $link->execute([$deliveryId, $id, $l]);
        }
        $what = implode(', ', $codes);
        log_activity($operatorId, 'orders', 'Created ' . $code, $what . ' to ' . strtolower($rec['recipient_name']));
        notify_team('deliveries', $code . ' scheduled', $what . ' to ' . strtolower($rec['recipient_name']) . ' on ' . date('M j', strtotime($date)) . '.', 'del-new:' . $code);
        return $code . ' scheduled.';
    });
}

/** scheduled -> in_transit -> delivered (delivered = the recipient confirmed) */
function advance_delivery(int $deliveryId, string $expected, int $operatorId = 0): string
{
    $next = ['scheduled' => 'in_transit', 'in_transit' => 'delivered'][$expected] ?? null;
    if ($next === null) {
        throw new ApiError('This delivery cannot move further.');
    }
    $pdo = db();
    $now = now_sql();
    $s = $pdo->prepare('UPDATE delivery_order SET status = ?, in_transit_at = IF(? = \'in_transit\', ?, in_transit_at), delivered_at = ? WHERE delivery_id = ? AND status = ?');
    $s->execute([$next, $next, $now, $next === 'delivered' ? $now : null, $deliveryId, $expected]);
    if ($s->rowCount() === 0) {
        throw new ApiError('This delivery was just updated.', 409);
    }
    $s = $pdo->prepare('SELECT delivery_code FROM delivery_order WHERE delivery_id = ?');
    $s->execute([$deliveryId]);
    $d = $s->fetch();
    $msg = $next === 'delivered' ? ' confirmed by the recipient.' : ' is on the way.';
    notify_team('deliveries', $d['delivery_code'] . ($next === 'delivered' ? ' delivered' : ' is in transit'), trim($msg, '. ') . '.', 'del-' . $next . ':' . $d['delivery_code']);
    if ($operatorId) {
        log_activity($operatorId, 'orders', 'Updated ' . $d['delivery_code'], $next === 'delivered' ? 'Delivered' : 'In transit');
    }
    return $d['delivery_code'] . $msg;
}

/** The Admin's final approval: QC and blending -> Released. Released batches can then be delivered (Logistics). */
function release_batch(int $adminId, int $batchId): string
{
    return in_transaction(function (PDO $pdo) use ($adminId, $batchId) {
        $s = $pdo->prepare('SELECT batch_code, stage FROM batch WHERE batch_id = ? FOR UPDATE');
        $s->execute([$batchId]);
        $b = $s->fetch();
        if (!$b) {
            throw new ApiError('Batch not found.', 404);
        }
        $last = count(batch_stages()) - 1;
        if ((int) $b['stage'] !== $last - 1) {
            throw new ApiError($b['batch_code'] . ' is not waiting for release.', 409);
        }
        $held = $pdo->prepare('SELECT decision FROM batch_decision WHERE batch_id = ?');
        $held->execute([$batchId]);
        if ($why = $held->fetchColumn()) {
            throw new ApiError($b['batch_code'] . ' is ' . str_replace('_', ' ', $why) . '. Change its clearance in Testing Records first.', 409);
        }
        $pdo->prepare('UPDATE batch SET stage = ?, updated_at = ? WHERE batch_id = ?')->execute([$last, now_sql(), $batchId]);
        log_batch_stage($batchId, $last, $adminId);
        notify_team('batches', $b['batch_code'] . ' released', 'The Admin approved it. It can now be delivered to a pilot recipient.', 'batch-released:' . $b['batch_code']);
        return $b['batch_code'] . ' released.';
    });
}
