<?php
declare(strict_types=1);

/** Operator portal: dashboard data, deposit verification, pickups, batches and deliveries. */

require_once __DIR__ . '/donor.php';
require_once __DIR__ . '/sensor.php';

const BATCH_STAGES = ['Intake', 'Pretreatment', 'FFA screening', 'Reaction', 'Purification', 'QC and blending', 'Released'];
const FFA_STAGE    = 2; // a batch cannot leave this stage without a test result

function operator_state(): array
{
    $pdo = db();

    $bins = array_map(function ($r) {
        $capacity = (float) $r['bin_capacity'];
        $volume   = (float) $r['bin_current_volume'];
        $fill     = fill_percent($volume, $capacity);
        $health   = bin_health($r['bin_status'], $fill);
        return [
            'id'            => $r['bin_code'],
            'location'      => $r['location_name'],
            'capacity_l'    => $capacity,
            'volume_l'      => $volume,
            'fill_pct'      => $fill,
            'temperature_c' => (float) $r['bin_temperature'],
            'moisture_pct'  => (float) $r['bin_current_moisture'],
            'health'        => $health['key'],
            'health_label'  => $health['key'] === 'near_capacity' ? 'Needs pickup' : ($health['key'] === 'offline' ? 'Offline' : 'Online'),
        ];
    }, $pdo->query(
        'SELECT b.bin_code, b.bin_status, b.bin_capacity, b.bin_current_volume, b.bin_temperature, b.bin_current_moisture, l.location_name
           FROM bin b JOIN location l ON l.location_id = b.location_id ORDER BY b.bin_code'
    )->fetchAll());

    $pending = pending_scans($pdo);

    $batches = array_map(fn ($r) => [
        'id'      => (int) $r['batch_id'],
        'code'    => $r['batch_code'],
        'liters'  => (float) $r['liters'],
        'stage'   => (int) $r['stage'],
        'ffa_pct' => $r['ffa_pct'] === null ? null : (float) $r['ffa_pct'],
        'updated_at' => $r['updated_at'],
    ], $pdo->query('SELECT batch_id, batch_code, liters, stage, ffa_pct, updated_at FROM batch ORDER BY batch_id DESC')->fetchAll());

    $s = $pdo->prepare(
        "SELECT delivery_id, delivery_code, destination, liters, status, scheduled_date, delivered_at FROM delivery_order
          WHERE status <> 'delivered' OR delivered_at >= ?
          ORDER BY scheduled_date, delivery_id"
    );
    $s->execute([date('Y-m-d 00:00:00')]);
    $deliveries = array_map(fn ($r) => [
        'id'          => (int) $r['delivery_id'],
        'code'        => $r['delivery_code'],
        'destination' => $r['destination'],
        'liters'      => (float) $r['liters'],
        'status'      => $r['status'],
        'date'        => $r['scheduled_date'],
    ], $s->fetchAll());

    $s = $pdo->prepare("SELECT COUNT(*) FROM pickup_request WHERE pickup_status = 'collected' AND pickup_collected_time >= ?");
    $s->execute([date('Y-m-d 00:00:00')]);

    return [
        'bins'           => $bins,
        'pending'        => $pending,
        'batches'        => $batches,
        'stages'         => BATCH_STAGES,
        'ffa_stage'      => FFA_STAGE,
        'deliveries'     => $deliveries,
        'pickups_today'  => (int) $s->fetchColumn(),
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
        'SELECT x.deposit_id, x.deposit_volume, x.deposited_at, x.donor_id,
                e.entry_code AS taken_code, t.first_name AS taken_first, t.last_name AS taken_last
           FROM deposit x
           LEFT JOIN donor_deposit e ON e.deposit_id = x.deposit_id
           LEFT JOIN donor_accounts t ON t.credential_id = x.donor_id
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
            $free   = $c['donor_id'] === null && $c['taken_code'] === null;
            $offset = (int) round(((new DateTimeImmutable($c['deposited_at']))->getTimestamp() - $scan->getTimestamp()) / 60);  // minutes after the scan
            $taken  = null;
            if (!$free) {
                $taken = $c['taken_code'] !== null ? $c['taken_code'] . ' (' . $c['taken_first'] . ' ' . $c['taken_last'] . ')' : 'Already linked to a donor';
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
        $s = $pdo->prepare('SELECT bin_id, donor_id, deposit_volume FROM deposit WHERE deposit_id = ? FOR UPDATE');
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
        if ($dep['donor_id'] !== null || $s->fetchColumn()) {
            throw new ApiError('That detection is already linked to another scan. Choose a different one.', 409);
        }

        $liters = (float) $dep['deposit_volume'];
        $points = (int) round($liters * points_per_liter());

        $pdo->prepare('UPDATE deposit SET donor_id = ? WHERE deposit_id = ?')->execute([$donorId, $depositId]);
        $pdo->prepare(
            "UPDATE donor_deposit SET status = 'verified', deposit_id = ?, points = ?, reviewed_at = ?, reviewed_by = ? WHERE entry_id = ?"
        )->execute([$depositId, $points, now_sql(), $operatorId, $entryId]);

        $before = donor_balance($donorId);
        $pdo->prepare('INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$donorId, $points, 'Deposit verified', $code, now_sql()]);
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
 */
function log_pickup(int $operatorId, string $binCode): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $binCode) {
        $s = $pdo->prepare('SELECT bin_id, bin_current_volume FROM bin WHERE bin_code = ? FOR UPDATE');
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
                "UPDATE pickup_request SET pickup_status = 'collected', pickup_collected_time = ?, pickup_collected_by = ?, pickup_collected_volume = ?
                  WHERE pickup_id = ?"
            )->execute([$now, $operatorId, $volume, (int) $open['pickup_id']]);
        } else {
            $code = sequence_code($pdo, 'PU', 4);
            $pdo->prepare(
                "INSERT INTO pickup_request (pickup_code, pickup_bin_id, pickup_requester_id, pickup_status, pickup_load_volume,
                                             pickup_requested_at, pickup_scheduled_time, pickup_collected_time, pickup_collected_by, pickup_collected_volume)
                 VALUES (?, ?, ?, 'collected', ?, ?, ?, ?, ?, ?)"
            )->execute([$code, $binId, $operatorId, $volume, $now, $now, $now, $operatorId, $volume]);
        }

        $pdo->prepare('UPDATE bin SET bin_current_volume = 0 WHERE bin_id = ?')->execute([$binId]);
        return sprintf('%s logged: %.1f L collected from %s.', $code, $volume, $binCode);
    });
}

function create_batch(int $operatorId, float $liters): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $liters) {
        $code = sequence_code($pdo, 'UCO', 4);
        $pdo->prepare('INSERT INTO batch (batch_code, liters, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$code, $liters, $operatorId, now_sql(), now_sql()]);
        return $code . ' created.';
    });
}

/** Moves a batch one stage forward. $expected stops a double click from skipping a stage. */
function advance_batch(int $batchId, int $expected): string
{
    return in_transaction(function (PDO $pdo) use ($batchId, $expected) {
        $s = $pdo->prepare('SELECT batch_code, stage, ffa_pct FROM batch WHERE batch_id = ? FOR UPDATE');
        $s->execute([$batchId]);
        $b = $s->fetch();
        if (!$b) {
            throw new ApiError('Batch not found.', 404);
        }
        $stage = (int) $b['stage'];
        if ($stage !== $expected) {
            throw new ApiError('This batch was just updated. Check its stage and try again.', 409);
        }
        if ($stage >= count(BATCH_STAGES) - 1) {
            throw new ApiError('This batch is already released.', 409);
        }
        if ($stage === FFA_STAGE && $b['ffa_pct'] === null) {
            throw new ApiError('Enter the FFA titration result first.', 409);
        }
        $pdo->prepare('UPDATE batch SET stage = stage + 1, updated_at = ? WHERE batch_id = ?')->execute([now_sql(), $batchId]);
        return $b['batch_code'] . ' moved to ' . BATCH_STAGES[$stage + 1] . '.';
    });
}

function save_ffa(int $batchId, float $ffa): string
{
    $pdo = db();
    $s = $pdo->prepare('UPDATE batch SET ffa_pct = ?, updated_at = ? WHERE batch_id = ? AND stage = ?');
    $s->execute([$ffa, now_sql(), $batchId, FFA_STAGE]);
    if ($s->rowCount() === 0) {
        throw new ApiError('A result can only be entered while the batch is in FFA screening.', 409);
    }
    $s = $pdo->prepare('SELECT batch_code FROM batch WHERE batch_id = ?');
    $s->execute([$batchId]);
    return 'FFA result saved for ' . $s->fetchColumn() . '.';
}

function create_delivery(int $operatorId, string $destination, float $liters, string $date): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $destination, $liters, $date) {
        $code = sequence_code($pdo, 'DEL', 4);
        $pdo->prepare('INSERT INTO delivery_order (delivery_code, destination, liters, scheduled_date, created_by) VALUES (?, ?, ?, ?, ?)')
            ->execute([$code, $destination, $liters, $date, $operatorId]);
        return $code . ' scheduled.';
    });
}

/** scheduled -> in_transit -> delivered */
function advance_delivery(int $deliveryId, string $expected): string
{
    $next = ['scheduled' => 'in_transit', 'in_transit' => 'delivered'][$expected] ?? null;
    if ($next === null) {
        throw new ApiError('This delivery cannot move further.');
    }
    $pdo = db();
    $s = $pdo->prepare('UPDATE delivery_order SET status = ?, delivered_at = ? WHERE delivery_id = ? AND status = ?');
    $s->execute([$next, $next === 'delivered' ? now_sql() : null, $deliveryId, $expected]);
    if ($s->rowCount() === 0) {
        throw new ApiError('This delivery was just updated.', 409);
    }
    $s = $pdo->prepare('SELECT delivery_code FROM delivery_order WHERE delivery_id = ?');
    $s->execute([$deliveryId]);
    return $s->fetchColumn() . ($next === 'delivered' ? ' delivered.' : ' is on the way.');
}
