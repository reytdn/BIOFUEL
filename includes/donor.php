<?php
declare(strict_types=1);

/** Donor portal: reading the dashboard data and changing BioPoints. */

require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/bins.php';
require_once __DIR__ . '/rewards.php';

function now_sql(): string
{
    return date('Y-m-d H:i:s');
}

function donor_balance(int $donorId): int
{
    $s = db()->prepare('SELECT COALESCE(SUM(delta), 0) FROM point_ledger WHERE donor_id = ?');
    $s->execute([$donorId]);
    return (int) $s->fetchColumn();
}

function notify_donor(int $donorId, string $kind, string $title, string $body): void
{
    db()->prepare('INSERT INTO notification (donor_id, kind, title, body, created_at) VALUES (?, ?, ?, ?, ?)')
        ->execute([$donorId, $kind, $title, $body, now_sql()]);
}

function donor_alerts(int $donorId): array
{
    $s = db()->prepare('SELECT sms, in_app, reward_reminders FROM donor_alert_setting WHERE donor_id = ?');
    $s->execute([$donorId]);
    $r = $s->fetch() ?: ['sms' => 1, 'in_app' => 1, 'reward_reminders' => 1];
    return ['sms' => (bool) $r['sms'], 'in_app' => (bool) $r['in_app'], 'reward_reminders' => (bool) $r['reward_reminders']];
}

/**
 * Everything the donor pages show. One request keeps every figure consistent.
 * A deposit here is the donor's QR scan. Its volume comes from the detected deposit it was matched with,
 * so liters stay empty (null) until an operator verifies it.
 */
function donor_state(int $donorId): array
{
    $pdo = db();

    $s = $pdo->prepare(
        'SELECT d.entry_code, b.bin_code, d.status, pl.delta AS points, d.scanned_at, l.location_name,
                x.deposit_volume, x.deposited_at
           FROM donor_deposit d
           JOIN bin b ON b.bin_id = d.bin_id
           JOIN location l ON l.location_id = b.location_id
           LEFT JOIN deposit x ON x.deposit_id = d.deposit_id
           LEFT JOIN point_ledger pl ON pl.reference = d.entry_code AND pl.donor_id = d.donor_id
          WHERE d.donor_id = ?
          ORDER BY d.scanned_at DESC, d.entry_id DESC'
    );
    $s->execute([$donorId]);
    $deposits = array_map(fn ($r) => [
        'code'        => $r['entry_code'],
        'bin_code'    => $r['bin_code'],
        'location'    => $r['location_name'],
        'liters'      => $r['deposit_volume'] === null ? null : (float) $r['deposit_volume'],
        'status'      => $r['status'],
        'points'      => $r['points'] === null ? null : (int) $r['points'],
        'created_at'  => $r['scanned_at'],      // when the QR code was scanned
        'detected_at' => $r['deposited_at'],    // when the sensor detected the oil (null until matched)
    ], $s->fetchAll());

    $verified = array_values(array_filter($deposits, fn ($d) => $d['status'] === 'verified'));

    $s = $pdo->prepare(
        'SELECT p.ledger_id, p.delta, p.reason, p.reference, p.created_at, t.counts_as_earned FROM point_ledger p
           JOIN ledger_entry_type t ON t.type_id = p.type_id
          WHERE p.donor_id = ? ORDER BY p.created_at DESC, p.ledger_id DESC'
    );
    $s->execute([$donorId]);
    $ledger = $s->fetchAll();
    $balance = array_sum(array_map(fn ($r) => (int) $r['delta'], $ledger));
    // Refunds (cancelled redemptions) give points back but are not "earned", so they don't count toward the tier.
    $earned  = array_sum(array_map(fn ($r) => (int) $r['counts_as_earned'] ? max(0, (int) $r['delta']) : 0, $ledger));

    $s = $pdo->prepare(
        'SELECT notification_id, kind, title, body, created_at, read_at FROM notification
          WHERE donor_id = ? ORDER BY created_at DESC, notification_id DESC LIMIT 100'
    );
    $s->execute([$donorId]);
    $notifications = array_map(fn ($r) => [
        'id'         => (int) $r['notification_id'],
        'kind'       => $r['kind'],
        'title'      => $r['title'],
        'body'       => $r['body'],
        'created_at' => $r['created_at'],
        'read'       => $r['read_at'] !== null,
    ], $s->fetchAll());

    $s = $pdo->prepare('SELECT COUNT(*) FROM notification WHERE donor_id = ? AND read_at IS NULL');
    $s->execute([$donorId]);
    $unread = (int) $s->fetchColumn();

    // Only rewards the admin has enabled; stock null = unlimited.
    $rewards = array_map(
        fn ($r) => [
            'id'          => (int) $r['reward_id'],
            'name'        => $r['reward_name'],
            'description' => (string) $r['description'],
            'cost'        => (int) $r['cost'],
            'stock'       => $r['stock'] === null ? null : (int) $r['stock'],
        ],
        $pdo->query('SELECT reward_id, reward_name, description, cost, stock FROM reward WHERE is_active = 1 ORDER BY cost')->fetchAll()
    );

    // The donor's own redemptions, so they can see when the admin hands a reward over.
    $s = $pdo->prepare('SELECT claim_code, reward_name, cost, status, created_at FROM reward_claim WHERE donor_id = ? ORDER BY created_at DESC, claim_id DESC LIMIT 10');
    $s->execute([$donorId]);
    $claims = array_map(fn ($r) => [
        'code' => $r['claim_code'], 'reward' => $r['reward_name'], 'cost' => (int) $r['cost'],
        'status' => $r['status'], 'created_at' => $r['created_at'],
    ], $s->fetchAll());

    $tier = tier_for($earned);
    $next = next_tier_for($earned);

    // Leaderboard: points earned from deposits since the 1st of this month.
    $s = $pdo->prepare(
        'SELECT p.donor_id, f.affiliation_name, a.first_name, a.last_name, SUM(p.delta) AS pts
           FROM point_ledger p
           JOIN donor_accounts a ON a.credential_id = p.donor_id
           JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE p.' . EARNED_SQL . ' AND p.created_at >= ?
          GROUP BY p.donor_id, f.affiliation_name, a.first_name, a.last_name
          ORDER BY pts DESC, p.donor_id'
    );
    $s->execute([date('Y-m-01 00:00:00')]);
    $board = [];
    $mine  = null;
    foreach ($s->fetchAll() as $i => $r) {
        $row = ['rank' => $i + 1, // other donors see this list, so an individual is shown as "Juan C."
            'name' => $r['affiliation_name'] === 'Individual' ? $r['first_name'] . ' ' . mb_substr($r['last_name'], 0, 1) . '.' : $r['affiliation_name'], 'points' => (int) $r['pts'], 'you' => (int) $r['donor_id'] === $donorId];
        if ($row['you']) {
            $mine = $row;
        }
        if ($i < 5) {
            $board[] = $row;
        }
    }
    if ($mine && $mine['rank'] > 5) {
        $board[] = $mine;
    }

    // Liters per week (last 8 weeks) and per month (last 6 months), verified deposits only.
    $weekly = [];
    $monday = new DateTimeImmutable('monday this week');
    for ($i = 7; $i >= 0; $i--) {
        $start = $monday->modify("-{$i} weeks");
        $weekly[$start->format('Y-m-d')] = ['label' => $start->format('M j'), 'key' => $start->format('Y-m-d'), 'liters' => 0.0, 'count' => 0];
    }
    $monthly = [];
    $first = new DateTimeImmutable('first day of this month');
    for ($i = 5; $i >= 0; $i--) {
        $m = $first->modify("-{$i} months");
        $monthly[$m->format('Y-m')] = ['label' => $m->format('M'), 'key' => $m->format('Y-m'), 'liters' => 0.0, 'count' => 0];
    }
    foreach ($verified as $d) {
        $when = new DateTimeImmutable($d['created_at']);
        $w = $when->modify('monday this week')->format('Y-m-d');
        if (isset($weekly[$w])) {
            $weekly[$w]['liters'] = round($weekly[$w]['liters'] + $d['liters'], 2);
            $weekly[$w]['count']++;
        }
        $m = $when->format('Y-m');
        if (isset($monthly[$m])) {
            $monthly[$m]['liters'] = round($monthly[$m]['liters'] + $d['liters'], 2);
            $monthly[$m]['count']++;
        }
    }

    $bins = array_map(function ($r) {
        $fill = fill_percent((float) $r['bin_current_volume'], (float) $r['bin_capacity']);
        return [
            'id'       => $r['bin_code'],
            'location' => $r['location_name'],
            'fill_pct' => $fill,
            'online'   => $r['bin_status'] === 'online',
        ];
    }, $pdo->query(
        'SELECT b.bin_code, b.bin_status, b.bin_capacity, b.bin_current_volume, l.location_name
           FROM bin b JOIN location l ON l.location_id = b.location_id ORDER BY b.bin_code'
    )->fetchAll());

    return [
        'points'          => $balance,
        'earned'          => $earned,
        'total_liters'    => round(array_sum(array_column($verified, 'liters')), 2),
        'verified_count'  => count($verified),
        'pending_count'   => count(array_filter($deposits, fn ($d) => $d['status'] === 'pending')),
        'points_per_liter' => points_per_liter(),
        'tier'            => $tier['name'],
        'next_tier'       => $next ? ['name' => $next['name'], 'to_go' => $next['min'] - $earned] : null,
        'claims'          => $claims,
        'deposits'        => $deposits,
        'activity'        => array_map(fn ($r) => [
            'title'      => $r['reason'],
            'reference'  => $r['reference'],
            'delta'      => (int) $r['delta'],
            'created_at' => $r['created_at'],
        ], array_slice($ledger, 0, 20)),
        'notifications'   => $notifications,
        'unread'          => $unread,
        'alerts'          => donor_alerts($donorId),
        'rewards'         => $rewards,
        'leaderboard'     => $board,
        'my_rank'         => $mine['rank'] ?? null,
        'weekly'          => array_values($weekly),
        'monthly'         => array_values($monthly),
        'bins'            => $bins,
        'server_time'     => now_sql(),
    ];
}

/**
 * Records a donor's QR scan as a pending deposit and returns its code (DEP-26-000001).
 * No volume is entered: the bin's sensor measures the pour, and an operator matches the scan with it.
 */
function record_donor_deposit(int $donorId, string $binCode): string
{
    return in_transaction(function (PDO $pdo) use ($donorId, $binCode) {
        $s = $pdo->prepare('SELECT bin_id, bin_status FROM bin WHERE bin_code = ?');
        $s->execute([$binCode]);
        $bin = $s->fetch();
        if (!$bin) {
            throw new ApiError('That bin does not exist.', 404);
        }
        if ($bin['bin_status'] !== 'online') {
            throw new ApiError($binCode . ' is offline. Choose another bin.');
        }
        $s = $pdo->prepare("SELECT COUNT(*) FROM donor_deposit WHERE donor_id = ? AND status = 'pending'");
        $s->execute([$donorId]);
        if ((int) $s->fetchColumn() >= 5) {
            throw new ApiError('You already have 5 deposits waiting for verification.', 409);
        }

        $code = sequence_code($pdo, 'DEP', 6);
        $pdo->prepare('INSERT INTO donor_deposit (entry_code, donor_id, bin_id, scanned_at) VALUES (?, ?, ?, ?)')
            ->execute([$code, $donorId, (int) $bin['bin_id'], now_sql()]);
        notify_donor($donorId, 'deposits', 'Scan recorded', sprintf('%s at %s is waiting for verification.', $code, $binCode));
        return $code;
    });
}

/** Spends points on a reward. */
function redeem_reward(int $donorId, int $rewardId): array
{
    return in_transaction(function (PDO $pdo) use ($donorId, $rewardId) {
        // Locking the donor's row makes two quick clicks wait for each other, so points can't be spent twice.
        $s = $pdo->prepare('SELECT credential_id FROM donor_accounts WHERE credential_id = ? FOR UPDATE');
        $s->execute([$donorId]);

        // FOR UPDATE: two donors redeeming the last item at the same moment can't both get it.
        $s = $pdo->prepare('SELECT reward_name, cost, stock FROM reward WHERE reward_id = ? AND is_active = 1 FOR UPDATE');
        $s->execute([$rewardId]);
        $reward = $s->fetch();
        if (!$reward) {
            throw new ApiError('That reward is not available.', 404);
        }
        if ($reward['stock'] !== null && (int) $reward['stock'] <= 0) {
            throw new ApiError($reward['reward_name'] . ' is out of stock.', 409);
        }
        $cost    = (int) $reward['cost'];
        $balance = donor_balance($donorId);
        if ($balance < $cost) {
            throw new ApiError('Not enough BioPoints for this reward.', 409);
        }

        $code = 'BL-' . strtoupper(bin2hex(random_bytes(4)));
        $pdo->prepare('INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$donorId, ledger_type('redemption'), -$cost, 'Redeemed ' . $reward['reward_name'], $code, now_sql()]);
        $pdo->prepare('INSERT INTO reward_claim (claim_code, donor_id, reward_id, reward_name, cost, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$code, $donorId, $rewardId, $reward['reward_name'], $cost, now_sql()]);
        if ($reward['stock'] !== null) {
            $pdo->prepare('UPDATE reward SET stock = stock - 1 WHERE reward_id = ?')->execute([$rewardId]);
        }
        notify_donor($donorId, 'rewards', 'Reward redeemed', sprintf('%s redeemed (-%d pts). Claim code %s.', $reward['reward_name'], $cost, $code));

        return ['code' => $code, 'reward' => $reward['reward_name'], 'balance' => $balance - $cost];
    });
}
