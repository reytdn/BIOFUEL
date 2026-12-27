<?php
declare(strict_types=1);

/** Admin side of the Donor Reward System: reading the page data and changing rewards, rules, claims and points. */

require_once __DIR__ . '/accounts.php';
require_once __DIR__ . '/donor.php';   // donor_balance(), notify_donor(), now_sql(); also loads auth, db, helpers
require_once __DIR__ . '/rewards.php';

/** Start of the chosen period as 'Y-m-d H:i:s' (week = since Monday, month = since the 1st, all = no limit). */
function rewards_period_start(string $range): string
{
    switch ($range) {
        case 'week':
            return (new DateTimeImmutable('monday this week'))->format('Y-m-d 00:00:00');
        case 'month':
            return date('Y-m-01 00:00:00');
        case 'all':
            return '1970-01-01 00:00:00';
        default:
            throw new ApiError('Unknown range.', 422);
    }
}

function donor_full_name(array $r): string
{
    return trim($r['first_name'] . ' ' . $r['last_name']);
}

/** Everything the admin Donor Reward System page shows. One request keeps every figure consistent. */
function admin_rewards_state(string $range): array
{
    $pdo  = db();
    $from = rewards_period_start($range);
    $tiers = reward_tiers();

    // ---- Donors, ranked by points earned in the period ----
    $s = $pdo->prepare(
        'SELECT a.credential_id AS donor_id, a.account_code, a.first_name, a.last_name, f.affiliation_name, u.email,
                COALESCE((SELECT SUM(delta) FROM point_ledger WHERE donor_id = a.credential_id), 0) AS balance,
                COALESCE((SELECT SUM(delta) FROM point_ledger WHERE donor_id = a.credential_id AND ' . EARNED_SQL . '), 0) AS lifetime,
                COALESCE((SELECT SUM(delta) FROM point_ledger WHERE donor_id = a.credential_id AND ' . EARNED_SQL . ' AND created_at >= ?), 0) AS period_pts,
                COALESCE((SELECT SUM(x.deposit_volume) FROM donor_deposit dd JOIN deposit x ON x.deposit_id = dd.deposit_id
                           WHERE dd.donor_id = a.credential_id AND dd.status = \'verified\' AND dd.reviewed_at >= ?), 0) AS period_liters
           FROM donor_accounts a
           JOIN affiliation f      ON f.affiliation_id = a.affiliation_id
           JOIN user_credentials u ON u.credential_id = a.credential_id
          WHERE u.is_active = 1
          ORDER BY period_pts DESC, lifetime DESC, a.credential_id'
    );
    $s->execute([$from, $from]);
    $donors = [];
    foreach ($s->fetchAll() as $i => $r) {
        $tier = tier_for((int) $r['lifetime']);
        $donors[] = [
            'rank'     => $i + 1,
            'id'       => (int) $r['donor_id'],      // credential_id: what actions send back
            'code'     => $r['account_code'],        // readable account ID: what people see
            'name'     => donor_label($r),
            'person'   => donor_full_name($r),
            'email'    => $r['email'],
            'liters'   => round((float) $r['period_liters'], 2),
            'points'   => (int) $r['period_pts'],
            'balance'  => (int) $r['balance'],
            'lifetime' => (int) $r['lifetime'],
            'tier'     => $tier['name'],
        ];
    }

    // ---- Summary cards ----
    $s = $pdo->prepare("SELECT COUNT(DISTINCT donor_id) FROM donor_deposit WHERE status = 'verified' AND reviewed_at >= ?");
    $s->execute([$from]);
    $active = (int) $s->fetchColumn();

    $s = $pdo->prepare('SELECT COALESCE(SUM(delta), 0) FROM point_ledger WHERE ' . EARNED_SQL . ' AND created_at >= ?');
    $s->execute([$from]);
    $issued = (int) $s->fetchColumn();

    $s = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(cost), 0) FROM reward_claim WHERE status <> 'cancelled' AND created_at >= ?");
    $s->execute([$from]);
    [$redeemed, $spent] = array_map('intval', $s->fetch(PDO::FETCH_NUM));

    $s = $pdo->prepare(
        "SELECT COALESCE(SUM(x.deposit_volume), 0) FROM donor_deposit dd JOIN deposit x ON x.deposit_id = dd.deposit_id
          WHERE dd.status = 'verified' AND dd.reviewed_at >= ?"
    );
    $s->execute([$from]);
    $liters = round((float) $s->fetchColumn(), 2);

    $pending = (int) $pdo->query("SELECT COUNT(*) FROM reward_claim WHERE status = 'pending'")->fetchColumn();

    // ---- Catalog (admin sees disabled rewards too) ----
    $rewards = array_map(fn ($r) => [
        'id'          => (int) $r['reward_id'],
        'name'        => $r['reward_name'],
        'description' => (string) $r['description'],
        'cost'        => (int) $r['cost'],
        'stock'       => $r['stock'] === null ? null : (int) $r['stock'],
        'active'      => (bool) $r['is_active'],
        'redeemed'    => (int) $r['redeemed'],
    ], $pdo->query(
        "SELECT r.reward_id, r.reward_name, r.description, r.cost, r.stock, r.is_active,
                (SELECT COUNT(*) FROM reward_claim c WHERE c.reward_id = r.reward_id AND c.status <> 'cancelled') AS redeemed
           FROM reward r
          ORDER BY r.is_active DESC, r.cost, r.reward_id"
    )->fetchAll());

    // ---- Redemptions: pending first, then newest ----
    $claims = array_map(fn ($r) => [
        'id'         => (int) $r['claim_id'],
        'code'       => $r['claim_code'],
        'donor_id'   => (int) $r['donor_id'],
        'donor_code' => $r['account_code'],
        'donor'      => donor_label($r),
        'person'     => donor_full_name($r),
        'reward'     => $r['reward_name'],
        'cost'       => (int) $r['cost'],
        'status'     => $r['status'],
        'created_at' => $r['created_at'],
        'handled_at' => $r['handled_at'],
    ], $pdo->query(
        "SELECT c.claim_id, c.claim_code, c.donor_id, c.reward_name, c.cost, c.status, c.created_at, c.handled_at,
                a.account_code, a.first_name, a.last_name, f.affiliation_name
           FROM reward_claim c
           JOIN donor_accounts a ON a.credential_id = c.donor_id
           JOIN affiliation f    ON f.affiliation_id = a.affiliation_id
          ORDER BY (c.status = 'pending') DESC, c.created_at DESC, c.claim_id DESC
          LIMIT 40"
    )->fetchAll());

    return [
        'range'    => $range,
        'stats'    => [
            'registered'    => count($donors),
            'active'        => $active,
            'points_issued' => $issued,
            'redeemed'      => $redeemed,
            'points_spent'  => $spent,
            'liters'        => $liters,
            'pending'       => $pending,
        ],
        'donors'   => $donors,
        'rewards'  => $rewards,
        'claims'   => $claims,
        'rule'     => ['points_per_liter' => points_per_liter(), 'tiers' => $tiers],
        'server_time' => now_sql(),
    ];
}

/* ---------- Catalog ---------- */

function save_reward(int $adminId, ?int $id, string $name, int $cost, string $description, ?int $stock, bool $active): string
{
    $name = trim($name);
    $description = trim($description);
    if ($name === '' || mb_strlen($name) > 80) {
        throw new ApiError('Enter a reward name (up to 80 characters).');
    }
    if ($cost < 1 || $cost > 100000) {
        throw new ApiError('Cost must be from 1 to 100,000 points.');
    }
    if (mb_strlen($description) > 160) {
        throw new ApiError('Description can be up to 160 characters.');
    }
    if ($stock !== null && ($stock < 0 || $stock > 100000)) {
        throw new ApiError('Stock must be from 0 to 100,000, or empty for unlimited.');
    }

    $pdo = db();
    try {
        if ($id === null) {
            $pdo->prepare('INSERT INTO reward (reward_name, description, cost, stock, is_active, updated_at, updated_by) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$name, $description, $cost, $stock, $active ? 1 : 0, now_sql(), $adminId]);
            return $name . ' added to the catalog.';
        }
        $s = $pdo->prepare('UPDATE reward SET reward_name = ?, description = ?, cost = ?, stock = ?, is_active = ?, updated_at = ?, updated_by = ? WHERE reward_id = ?');
        $s->execute([$name, $description, $cost, $stock, $active ? 1 : 0, now_sql(), $adminId, $id]);
        $exists = $pdo->prepare('SELECT COUNT(*) FROM reward WHERE reward_id = ?');
        $exists->execute([$id]);
        if (!(int) $exists->fetchColumn()) {
            throw new ApiError('That reward no longer exists.', 404);
        }
        return $name . ' updated.';
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            throw new ApiError('A reward with that name already exists.', 409);
        }
        throw $e;
    }
}

function set_reward_active(int $adminId, int $id, bool $active): string
{
    $pdo = db();
    $pdo->prepare('UPDATE reward SET is_active = ?, updated_at = ?, updated_by = ? WHERE reward_id = ?')
        ->execute([$active ? 1 : 0, now_sql(), $adminId, $id]);
    $s = $pdo->prepare('SELECT reward_name FROM reward WHERE reward_id = ?');
    $s->execute([$id]);
    $name = $s->fetchColumn();
    if ($name === false) {
        throw new ApiError('That reward no longer exists.', 404);
    }
    return $name . ($active ? ' enabled. Donors can redeem it now.' : ' disabled. Donors no longer see it.');
}

function delete_reward(int $id): string
{
    $pdo = db();
    $s = $pdo->prepare('SELECT reward_name FROM reward WHERE reward_id = ?');
    $s->execute([$id]);
    $name = $s->fetchColumn();
    if ($name === false) {
        throw new ApiError('That reward no longer exists.', 404);
    }
    $s = $pdo->prepare('SELECT COUNT(*) FROM reward_claim WHERE reward_id = ?');
    $s->execute([$id]);
    if ((int) $s->fetchColumn() > 0) {
        throw new ApiError($name . ' has been redeemed before, so it cannot be deleted. Disable it instead.', 409);
    }
    $pdo->prepare('DELETE FROM reward WHERE reward_id = ?')->execute([$id]);
    return $name . ' deleted.';
}

/* ---------- Points rule and tiers ---------- */

/** $tiers: list of ['id' => int, 'min' => int] for every tier, in any order. The lowest tier must start at 0. */
function save_rule(int $adminId, int $rate, array $tiers): string
{
    if ($rate < 1 || $rate > 1000) {
        throw new ApiError('Points per liter must be from 1 to 1,000.');
    }
    $current = reward_tiers();
    $byId = [];
    foreach ($tiers as $t) {
        $byId[(int) ($t['id'] ?? 0)] = $t['min'] ?? null;
    }
    $new = [];
    foreach ($current as $c) {
        $min = $byId[$c['id']] ?? null;
        if (!is_numeric($min) || (int) $min < 0 || (int) $min > 10000000) {
            throw new ApiError('Enter a points threshold for every tier.');
        }
        $new[] = ['id' => $c['id'], 'name' => $c['name'], 'min' => (int) $min];
    }
    if ($new[0]['min'] !== 0) {
        throw new ApiError($new[0]['name'] . ' must start at 0 points.');
    }
    for ($i = 1; $i < count($new); $i++) {
        if ($new[$i]['min'] <= $new[$i - 1]['min']) {
            throw new ApiError($new[$i]['name'] . ' must need more points than ' . $new[$i - 1]['name'] . '.');
        }
    }

    in_transaction(function (PDO $pdo) use ($adminId, $rate, $new) {
        $pdo->prepare(
            "INSERT INTO app_setting (setting_key, setting_value, updated_at, updated_by) VALUES ('points_per_liter', ?, ?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)"
        )->execute([(string) $rate, now_sql(), $adminId]);
        $u = $pdo->prepare('UPDATE reward_tier SET min_points = ? WHERE tier_id = ?');
        foreach ($new as $t) {
            $u->execute([$t['min'], $t['id']]);
        }
    });
    return 'Points rule saved. New rate applies to deposits verified from now on.';
}

/* ---------- Redemptions ---------- */

/** Marks a pending redemption as handed over, or cancels it (points and stock go back). */
function update_claim(int $adminId, int $claimId, string $status): string
{
    if (!in_array($status, ['claimed', 'cancelled'], true)) {
        throw new ApiError('Unknown status.');
    }
    return in_transaction(function (PDO $pdo) use ($adminId, $claimId, $status) {
        $s = $pdo->prepare('SELECT claim_code, donor_id, reward_id, reward_name, cost, status FROM reward_claim WHERE claim_id = ? FOR UPDATE');
        $s->execute([$claimId]);
        $c = $s->fetch();
        if (!$c) {
            throw new ApiError('Redemption not found.', 404);
        }
        if ($c['status'] !== 'pending') {
            throw new ApiError($c['claim_code'] . ' was already ' . $c['status'] . '.', 409);
        }

        $pdo->prepare('UPDATE reward_claim SET status = ?, handled_at = ?, handled_by = ? WHERE claim_id = ?')
            ->execute([$status, now_sql(), $adminId, $claimId]);

        if ($status === 'claimed') {
            notify_donor($c['donor_id'], 'rewards', 'Reward claimed', sprintf('%s (%s) has been handed over. Enjoy!', $c['reward_name'], $c['claim_code']));
            return $c['claim_code'] . ' marked as claimed.';
        }

        $pdo->prepare('INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$c['donor_id'], ledger_type('refund'), (int) $c['cost'], 'Refund: ' . $c['reward_name'], REFUND_PREFIX . $c['claim_code'], now_sql()]);
        $pdo->prepare('UPDATE reward SET stock = stock + 1 WHERE reward_id = ? AND stock IS NOT NULL')->execute([(int) $c['reward_id']]);
        notify_donor($c['donor_id'], 'rewards', 'Redemption cancelled', sprintf('%s (%s) was cancelled. %d BioPoints were returned.', $c['reward_name'], $c['claim_code'], $c['cost']));
        return $c['claim_code'] . ' cancelled. ' . $c['cost'] . ' points returned to the donor.';
    });
}

/* ---------- Manual points ---------- */

function adjust_points(int $adminId, int $donorId, int $delta, string $reason): string
{
    $reason = trim($reason);
    if ($delta === 0 || abs($delta) > 10000) {
        throw new ApiError('Enter a points amount from 1 to 10,000 (use a minus sign to remove points).');
    }
    if ($reason === '' || mb_strlen($reason) > 90) {
        throw new ApiError('Enter a reason (up to 90 characters).');
    }
    return in_transaction(function (PDO $pdo) use ($donorId, $delta, $reason) {
        $s = $pdo->prepare('SELECT credential_id FROM donor_accounts WHERE credential_id = ? FOR UPDATE');
        $s->execute([$donorId]);
        if ($s->fetchColumn() === false) {
            throw new ApiError('Donor not found.', 404);
        }
        $balance = donor_balance($donorId);
        if ($balance + $delta < 0) {
            throw new ApiError(sprintf('That would take the balance below zero (current balance %d).', $balance), 409);
        }
        $ref = ADJUST_PREFIX . strtoupper(bin2hex(random_bytes(4)));
        $pdo->prepare('INSERT INTO point_ledger (donor_id, type_id, delta, reason, reference, created_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$donorId, ledger_type('adjustment'), $delta, 'Admin adjustment: ' . $reason, $ref, now_sql()]);
        notify_donor(
            $donorId,
            'points',
            $delta > 0 ? sprintf('+%d BioPoints added', $delta) : sprintf('%d BioPoints removed', abs($delta)),
            'BioLoop admin: ' . $reason
        );
        return sprintf('%s%d points %s. New balance %d.', $delta > 0 ? '+' : '-', abs($delta), $delta > 0 ? 'added' : 'removed', $balance + $delta);
    });
}

/* ---------- CSV export ---------- */

function csv_row(array $cells): string
{
    $out = [];
    foreach ($cells as $c) {
        $c = (string) $c;
        // A leading = + - @ would run as a formula in Excel; a leading apostrophe stops that.
        if ($c !== '' && strpos("=+-@\t\r", $c[0]) !== false && !is_numeric($c)) {
            $c = "'" . $c;
        }
        $out[] = '"' . str_replace('"', '""', $c) . '"';
    }
    return implode(',', $out) . "\r\n";
}
