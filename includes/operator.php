<?php
declare(strict_types=1);

/** Operator portal: dashboard data, deposit verification, pickups, batches and deliveries. */

require_once __DIR__ . '/donor.php';
require_once __DIR__ . '/sensor.php';
require_once __DIR__ . '/tests.php';
require_once __DIR__ . '/operator_portal.php';

const FFA_STAGE    = 2; // a batch cannot leave this stage without a test result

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
        'ffa_pct' => $r['ffa_pct'] === null ? null : (float) $r['ffa_pct'],
        'updated_at' => $r['updated_at'],
    ], $pdo->query('SELECT b.batch_id, b.batch_code, b.liters, b.stage, v.ffa_pct, b.updated_at FROM batch b LEFT JOIN v_batch_ffa v ON v.batch_id = b.batch_id ORDER BY b.batch_id DESC')->fetchAll());

    $s = $pdo->prepare(order_select_sql() . ' WHERE d.status <> \'delivered\' OR d.delivered_at >= ? ORDER BY d.scheduled_date, d.delivery_id');
    $s->execute([date('Y-m-d 00:00:00')]);
    $deliveries = array_map(fn ($r) => [
        'id'          => (int) $r['delivery_id'],
        'code'        => $r['delivery_code'],
        'type'        => $r['order_type'],
        'destination' => $r['destination'],
        'route'       => order_route($r),
        'liters'      => (float) $r['liters'],
        'status'      => $r['status'],
        'date'        => $r['scheduled_date'],
    ], $s->fetchAll());

    $waiting = $pdo->query(
        "SELECT t.test_code, b.batch_code FROM test_result t JOIN batch b ON b.batch_id = t.batch_id WHERE t.outcome = 'pending' ORDER BY t.test_id"
    )->fetchAll();

    $s = $pdo->prepare("SELECT COUNT(*) FROM pickup_request WHERE pickup_status = 'collected' AND pickup_collected_time >= ?");
    $s->execute([date('Y-m-d 00:00:00')]);

    return [
        'bins'           => $bins,
        'pending'        => $pending,
        'batches'        => $batches,
        'stages'         => batch_stages(),
        'ffa_stage'      => FFA_STAGE,
        'deliveries'     => $deliveries,
        'pickups_today'  => (int) $s->fetchColumn(),
        'tests_pending'  => array_map(fn ($t) => ['code' => $t['test_code'], 'batch' => $t['batch_code']], $waiting),
        'can_release'    => OPERATOR_CAN_RELEASE,
        'today'          => date('Y-m-d'),
        'server_time'    => now_sql(),
    ];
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
 */
function log_pickup(int $operatorId, string $binCode, ?float $weightKg = null, string $note = ''): string
{
    $note = trim($note);
    if (mb_strlen($note) > 255) {
        throw new ApiError('The note can be up to 255 characters.', 422);
    }
    return in_transaction(function (PDO $pdo) use ($operatorId, $binCode, $weightKg, $note) {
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
        $kg = $weightKg !== null ? round($weightKg, 2) : round($volume * LITERS_TO_KG, 2);
        if ($weightKg !== null) {
            $volume = round($kg / LITERS_TO_KG, 2);   // keep litres and kg consistent: the batch uses litres
        }

        $now = now_sql();
        $s = $pdo->prepare(
            "SELECT pickup_id, pickup_code FROM pickup_request
              WHERE pickup_bin_id = ? AND pickup_status IN ('scheduled', 'en_route')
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

        $pdo->prepare('UPDATE bin SET bin_current_volume = 0, bin_marked_full = 0 WHERE bin_id = ?')->execute([$binId]);
        log_activity($operatorId, 'pickups', 'Logged pickup ' . $code, sprintf('%s • %.1f kg', $binCode, $kg));
        return sprintf('%s logged: %.1f kg collected from %s.', $code, $kg, $binCode);
    });
}

/**
 * Creates a batch. $binCodes are bins whose collected, not-yet-batched pickups go into it (the volume is their total);
 * with no bins chosen the operator types the volume.
 */
function create_batch(int $operatorId, ?float $liters, array $binCodes = []): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $liters, $binCodes) {
        $binCodes = array_values(array_unique(array_filter(array_map('strval', $binCodes))));
        $lines    = [];   // pickup_id => litres that go into this batch (batch_pickup)
        $bySource = [];   // bin_code => litres, for the activity text
        if ($binCodes) {
            foreach (unbatched_pickups(true, $binCodes) as $p) {
                $lines[$p['pickup_id']] = $p['remaining'];
                $bySource[$p['bin_code']] = ($bySource[$p['bin_code']] ?? 0) + $p['remaining'];
            }
            if (!$lines) {
                throw new ApiError('Those bins have no collected oil waiting for a batch. Log a pickup first.', 409);
            }
            $liters = round(array_sum($lines), 2);
        }
        if ($liters === null || $liters < 1 || $liters > 10000) {
            throw new ApiError('Volume must be from 1 to 10000 L.', 422);
        }

        $code = sequence_code($pdo, 'UCO', 4);
        $now  = now_sql();
        $pdo->prepare('INSERT INTO batch (batch_code, liters, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$code, $liters, $operatorId, $now, $now]);
        $batchId = (int) $pdo->lastInsertId();
        $link = $pdo->prepare('INSERT INTO batch_pickup (batch_id, pickup_id, liters) VALUES (?, ?, ?)');
        foreach ($lines as $pickupId => $l) {
            $link->execute([$batchId, $pickupId, $l]);
        }
        log_batch_stage($batchId, 0, $operatorId);
        log_activity($operatorId, 'batches', 'Created ' . $code, sprintf('%s%.1f L of UCO', $bySource ? implode(', ', array_keys($bySource)) . ' • ' : '', $liters));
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
        if ($stage >= $last) {
            throw new ApiError('This batch is already released.', 409);
        }
        if ($stage === FFA_STAGE) {
            $q = $pdo->prepare('SELECT ffa_pct FROM v_batch_ffa WHERE batch_id = ?');
            $q->execute([$batchId]);
            if ($q->fetchColumn() === false) {
                throw new ApiError('Enter the FFA titration result first.', 409);
            }
            $q = $pdo->prepare("SELECT outcome FROM test_result WHERE batch_id = ? AND stage = 'feedstock' ORDER BY test_id DESC LIMIT 1");
            $q->execute([$batchId]);
            if ($q->fetchColumn() === 'quarantine') {
                throw new ApiError('This batch is quarantined. Ask the Admin before moving it on.', 409);
            }
        }
        if ($stage === $last - 1 && !OPERATOR_CAN_RELEASE) {
            throw new ApiError('The Admin gives final approval before a batch is marked Released.', 403);
        }
        $pdo->prepare('UPDATE batch SET stage = stage + 1, updated_at = ? WHERE batch_id = ?')->execute([now_sql(), $batchId]);
        log_batch_stage($batchId, $stage + 1, $operatorId);
        if ($stage + 1 === FFA_STAGE) {
            ensure_pending_feedstock_test($pdo, $batchId);
        }
        if ($operatorId) {
            log_activity($operatorId, 'batches', 'Moved ' . $b['batch_code'], 'To ' . batch_stages()[$stage + 1]);
        }
        return $b['batch_code'] . ' moved to ' . batch_stages()[$stage + 1] . '.';
    });
}

/** The dashboard's quick FFA entry: a feedstock test with only the FFA value. */
function save_ffa(int $batchId, float $ffa, int $operatorId = 0): string
{
    $pdo = db();
    $s = $pdo->prepare('SELECT stage FROM batch WHERE batch_id = ?');
    $s->execute([$batchId]);
    if ((int) $s->fetchColumn() !== FFA_STAGE) {
        throw new ApiError('A result can only be entered while the batch is in FFA screening.', 409);
    }
    return record_test($operatorId, $batchId, 'feedstock', ['ffa' => $ffa]);
}

/**
 * Inbound: the oil of one or more bins goes to the hub (a delivery_bin line per bin).
 * Outbound: one or more Released batches go to an approved pilot recipient (a delivery_batch line per batch).
 * $reference is a bin or batch code, or a list of them. The route text on the pages is built from these lines.
 */
function create_delivery(int $operatorId, string $type, string|array $reference, string $destination, string $date): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $type, $reference, $destination, $date) {
        $codes = array_values(array_unique(array_filter(array_map(fn ($c) => trim((string) $c), (array) $reference))));
        if (!$codes) {
            throw new ApiError($type === 'inbound' ? 'Choose at least one bin.' : 'Choose at least one released batch.', 422);
        }
        $lines = [];   // [id, litres]
        if ($type === 'inbound') {
            foreach ($codes as $c) {
                $s = $pdo->prepare('SELECT bin_id, bin_code, bin_current_volume FROM bin WHERE bin_code = ?');
                $s->execute([strtoupper($c)]);
                $bin = $s->fetch();
                if (!$bin) {
                    throw new ApiError('Choose a bin.', 422);
                }
                // The litres to move: what the latest pickup collected, else what the bin holds now.
                $q = $pdo->prepare("SELECT pickup_collected_volume FROM pickup_request WHERE pickup_bin_id = ? AND pickup_status = 'collected' ORDER BY pickup_collected_time DESC, pickup_id DESC LIMIT 1");
                $q->execute([(int) $bin['bin_id']]);
                $l = (float) ($q->fetchColumn() ?: $bin['bin_current_volume']);
                if ($l <= 0) {
                    throw new ApiError($bin['bin_code'] . ' has no oil to collect.', 409);
                }
                $lines[] = [(int) $bin['bin_id'], $l];
            }
            $rec  = $pdo->query("SELECT recipient_id, recipient_name FROM recipient WHERE recipient_type = 'hub' AND is_active = 1 ORDER BY recipient_id LIMIT 1")->fetch();
            $what = implode(', ', array_map('strtoupper', $codes));
        } elseif ($type === 'outbound') {
            foreach ($codes as $c) {
                $s = $pdo->prepare('SELECT batch_id, batch_code, liters, stage FROM batch WHERE batch_code = ?');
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
            $q = $pdo->prepare("SELECT recipient_id, recipient_name FROM recipient WHERE recipient_name = ? AND recipient_type = 'pilot' AND is_active = 1");
            $q->execute([$destination]);
            if (!($rec = $q->fetch())) {
                throw new ApiError('Outbound deliveries go only to approved pilot recipients.', 422);
            }
            $what = implode(', ', $codes);
        } else {
            throw new ApiError('Choose inbound or outbound.', 422);
        }

        $code = sequence_code($pdo, 'DEL', 4);
        $pdo->prepare('INSERT INTO delivery_order (delivery_code, order_type, recipient_id, scheduled_date, created_by, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$code, $type, (int) $rec['recipient_id'], $date, $operatorId, now_sql()]);
        $deliveryId = (int) $pdo->lastInsertId();
        $link = $pdo->prepare($type === 'inbound'
            ? 'INSERT INTO delivery_bin (delivery_id, bin_id, liters) VALUES (?, ?, ?)'
            : 'INSERT INTO delivery_batch (delivery_id, batch_id, liters) VALUES (?, ?, ?)');
        foreach ($lines as [$id, $l]) {
            $link->execute([$deliveryId, $id, $l]);
        }
        $destination = $rec['recipient_name'];
        log_activity($operatorId, 'orders', 'Created ' . $code, $what . ($type === 'inbound' ? ' to hub' : ' to ' . strtolower($destination)));
        notify_team('deliveries', $code . ' scheduled', ucfirst($type) . ': ' . $what . ($type === 'inbound' ? ' to the hub' : ' to ' . strtolower($destination)) . ' on ' . date('M j', strtotime($date)) . '.', 'del-new:' . $code);
        return $code . ' scheduled.';
    });
}

/** scheduled -> in_transit -> delivered (outbound: delivered = the recipient confirmed) */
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
    $s = $pdo->prepare('SELECT delivery_code, order_type FROM delivery_order WHERE delivery_id = ?');
    $s->execute([$deliveryId]);
    $d = $s->fetch();
    $msg = $d['order_type'] === 'outbound' && $next === 'delivered' ? ' confirmed by the recipient.' : ($next === 'delivered' ? ' delivered.' : ' is on the way.');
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
        $pdo->prepare('UPDATE batch SET stage = ?, updated_at = ? WHERE batch_id = ?')->execute([$last, now_sql(), $batchId]);
        log_batch_stage($batchId, $last, $adminId);
        notify_team('batches', $b['batch_code'] . ' released', 'The Admin approved it. It can now be delivered to a pilot recipient.', 'batch-released:' . $b['batch_code']);
        return $b['batch_code'] . ' released.';
    });
}
