<?php
declare(strict_types=1);

/** Operator portal: dashboard data, deposit verification, pickups, batches and deliveries. */

require_once __DIR__ . '/donor.php';
require_once __DIR__ . '/sensor.php';

const BATCH_STAGES = ['Intake', 'Pretreatment', 'FFA screening', 'Reaction', 'Purification', 'QC and blending', 'Released'];
const FFA_STAGE    = 2; // a batch cannot leave this stage without a test result

function batch_code(int $id): string
{
    return sprintf('BATCH-%03d', $id);
}

function delivery_code(int $id): string
{
    return sprintf('DEL-%04d', $id);
}

function operator_state(): array
{
    $pdo = db();

    $bins = array_map(function ($r) {
        $capacity = (float) $r['bin_capacity'];
        $volume   = (float) $r['bin_current_volume'];
        $fill     = fill_percent($volume, $capacity);
        $health   = bin_health($r['bin_status'], $fill);
        return [
            'id'            => $r['bin_id'],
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
        'SELECT b.bin_id, b.bin_status, b.bin_capacity, b.bin_current_volume, b.bin_temperature, b.bin_current_moisture, l.location_name
           FROM bin b JOIN location l ON l.location_id = b.location_id ORDER BY b.bin_id'
    )->fetchAll());

    $pending = array_map(fn ($r) => [
        'id'         => (int) $r['entry_id'],
        'code'       => deposit_code((int) $r['entry_id']),
        'donor'      => $r['first_name'] . ' ' . $r['last_name'],
        'affiliation' => $r['affiliation_name'],
        'bin_id'     => $r['bin_id'],
        'liters'     => (float) $r['liters'],
        'created_at' => $r['created_at'],
    ], $pdo->query(
        "SELECT d.entry_id, d.bin_id, d.liters, d.created_at, a.first_name, a.last_name, f.affiliation_name
           FROM donor_deposit d
           JOIN donor_accounts a ON a.donor_id = d.donor_id
           JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE d.status = 'pending'
          ORDER BY d.created_at, d.entry_id"
    )->fetchAll());

    $batches = array_map(fn ($r) => [
        'id'      => (int) $r['batch_id'],
        'code'    => batch_code((int) $r['batch_id']),
        'liters'  => (float) $r['liters'],
        'stage'   => (int) $r['stage'],
        'ffa_pct' => $r['ffa_pct'] === null ? null : (float) $r['ffa_pct'],
        'updated_at' => $r['updated_at'],
    ], $pdo->query('SELECT batch_id, liters, stage, ffa_pct, updated_at FROM batch ORDER BY batch_id DESC')->fetchAll());

    $s = $pdo->prepare(
        "SELECT delivery_id, destination, liters, status, scheduled_date, delivered_at FROM delivery_order
          WHERE status <> 'delivered' OR delivered_at >= ?
          ORDER BY scheduled_date, delivery_id"
    );
    $s->execute([date('Y-m-d 00:00:00')]);
    $deliveries = array_map(fn ($r) => [
        'id'          => (int) $r['delivery_id'],
        'code'        => delivery_code((int) $r['delivery_id']),
        'destination' => $r['destination'],
        'liters'      => (float) $r['liters'],
        'status'      => $r['status'],
        'date'        => $r['scheduled_date'],
    ], $s->fetchAll());

    $s = $pdo->prepare('SELECT COUNT(*) FROM pickup_log WHERE collected_at >= ?');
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

/** Approve (with the measured volume) or reject a pending donor deposit. */
function review_deposit(string $operatorId, int $entryId, bool $approve, float $liters): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $entryId, $approve, $liters) {
        $s = $pdo->prepare('SELECT donor_id, bin_id, liters, status FROM donor_deposit WHERE entry_id = ? FOR UPDATE');
        $s->execute([$entryId]);
        $d = $s->fetch();
        if (!$d) {
            throw new ApiError('Deposit not found.', 404);
        }
        if ($d['status'] !== 'pending') {
            throw new ApiError('Someone already reviewed this deposit.', 409);
        }
        $code = deposit_code($entryId);

        if (!$approve) {
            $pdo->prepare("UPDATE donor_deposit SET status = 'rejected', reviewed_at = ?, reviewed_by = ? WHERE entry_id = ?")
                ->execute([now_sql(), $operatorId, $entryId]);
            notify_donor($d['donor_id'], 'deposits', 'Deposit not verified', $code . ' could not be verified. Ask the BioLoop team for details.');
            return $code . ' rejected.';
        }

        $s = $pdo->prepare('SELECT bin_capacity, bin_current_volume FROM bin WHERE bin_id = ? FOR UPDATE');
        $s->execute([$d['bin_id']]);
        $bin = $s->fetch();
        $room = (float) $bin['bin_capacity'] - (float) $bin['bin_current_volume'];
        if ($liters > $room + 0.001) {
            throw new ApiError(sprintf('%s only has room for %.1f L. Log a pickup or correct the volume.', $d['bin_id'], max(0, $room)), 409);
        }

        $s = $pdo->prepare('SELECT f.affiliation_name FROM donor_accounts a JOIN affiliation f ON f.affiliation_id = a.affiliation_id WHERE a.donor_id = ?');
        $s->execute([$d['donor_id']]);
        $source = (string) $s->fetchColumn();

        $pdo->prepare('INSERT INTO deposit (deposited_bin_id, deposit_source, deposit_volume, deposited_at) VALUES (?, ?, ?, ?)')
            ->execute([$d['bin_id'], $source, $liters, now_sql()]);
        $depositId = (int) $pdo->lastInsertId();

        $pdo->prepare('UPDATE bin SET bin_current_volume = bin_current_volume + ? WHERE bin_id = ?')->execute([$liters, $d['bin_id']]);

        $points = (int) round($liters * points_per_liter());
        $pdo->prepare(
            "UPDATE donor_deposit SET status = 'verified', liters = ?, points = ?, deposit_id = ?, reviewed_at = ?, reviewed_by = ? WHERE entry_id = ?"
        )->execute([$liters, $points, $depositId, now_sql(), $operatorId, $entryId]);

        $before = donor_balance($d['donor_id']);
        $pdo->prepare('INSERT INTO point_ledger (donor_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?)')
            ->execute([$d['donor_id'], $points, 'Deposit verified', $code, now_sql()]);
        notify_donor($d['donor_id'], 'points', "+{$points} BioPoints credited", sprintf('Your deposit %s (%.1f L) was verified.', $code, $liters));

        if (donor_alerts($d['donor_id'])['reward_reminders']) {
            $s = $pdo->prepare('SELECT reward_name, cost FROM reward WHERE is_active = 1 AND cost > ? AND cost <= ? ORDER BY cost DESC LIMIT 1');
            $s->execute([$before, $before + $points]);
            if ($r = $s->fetch()) {
                notify_donor($d['donor_id'], 'rewards', 'Reward available', sprintf('%s is ready to redeem (%d pts).', $r['reward_name'], $r['cost']));
            }
        }
        return "{$code} verified. {$points} BioPoints credited.";
    });
}

function log_pickup(string $operatorId, string $binId): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $binId) {
        $s = $pdo->prepare('SELECT bin_current_volume FROM bin WHERE bin_id = ? FOR UPDATE');
        $s->execute([$binId]);
        $volume = $s->fetchColumn();
        if ($volume === false) {
            throw new ApiError('Bin not found.', 404);
        }
        if ((float) $volume <= 0) {
            throw new ApiError($binId . ' is already empty.', 409);
        }
        $pdo->prepare('INSERT INTO pickup_log (bin_id, operator_id, liters, collected_at) VALUES (?, ?, ?, ?)')
            ->execute([$binId, $operatorId, $volume, now_sql()]);
        $pdo->prepare('UPDATE bin SET bin_current_volume = 0 WHERE bin_id = ?')->execute([$binId]);
        return sprintf('Pickup logged: %.1f L collected from %s.', (float) $volume, $binId);
    });
}

function create_batch(string $operatorId, float $liters): string
{
    $pdo = db();
    $pdo->prepare('INSERT INTO batch (liters, created_by, created_at, updated_at) VALUES (?, ?, ?, ?)')
        ->execute([$liters, $operatorId, now_sql(), now_sql()]);
    return batch_code((int) $pdo->lastInsertId()) . ' created.';
}

/** Moves a batch one stage forward. $expected stops a double click from skipping a stage. */
function advance_batch(int $batchId, int $expected): string
{
    return in_transaction(function (PDO $pdo) use ($batchId, $expected) {
        $s = $pdo->prepare('SELECT stage, ffa_pct FROM batch WHERE batch_id = ? FOR UPDATE');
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
        return batch_code($batchId) . ' moved to ' . BATCH_STAGES[$stage + 1] . '.';
    });
}

function save_ffa(int $batchId, float $ffa): string
{
    $s = db()->prepare('UPDATE batch SET ffa_pct = ?, updated_at = ? WHERE batch_id = ? AND stage = ?');
    $s->execute([$ffa, now_sql(), $batchId, FFA_STAGE]);
    if ($s->rowCount() === 0) {
        throw new ApiError('A result can only be entered while the batch is in FFA screening.', 409);
    }
    return 'FFA result saved for ' . batch_code($batchId) . '.';
}

function create_delivery(string $operatorId, string $destination, float $liters, string $date): string
{
    $pdo = db();
    $pdo->prepare('INSERT INTO delivery_order (destination, liters, scheduled_date, created_by) VALUES (?, ?, ?, ?)')
        ->execute([$destination, $liters, $date, $operatorId]);
    return delivery_code((int) $pdo->lastInsertId()) . ' scheduled.';
}

/** scheduled -> in_transit -> delivered */
function advance_delivery(int $deliveryId, string $expected): string
{
    $next = ['scheduled' => 'in_transit', 'in_transit' => 'delivered'][$expected] ?? null;
    if ($next === null) {
        throw new ApiError('This delivery cannot move further.');
    }
    $s = db()->prepare('UPDATE delivery_order SET status = ?, delivered_at = ? WHERE delivery_id = ? AND status = ?');
    $s->execute([$next, $next === 'delivered' ? now_sql() : null, $deliveryId, $expected]);
    if ($s->rowCount() === 0) {
        throw new ApiError('This delivery was just updated.', 409);
    }
    return delivery_code($deliveryId) . ($next === 'delivered' ? ' delivered.' : ' is on the way.');
}
