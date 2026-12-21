<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

const DEPOSIT_LIST_LIMIT = 200;

// GET api/deposit_list.php?bin_code=BIN-001&range=30d|week|today|all|custom[&from=YYYY-MM-DD&to=YYYY-MM-DD]
run_api(function () {
    require_admin_api();
    session_write_close();

    $binCode = require_bin_code();
    [$start, $end] = resolve_range((string) ($_GET['range'] ?? '30d'), $_GET['from'] ?? null, $_GET['to'] ?? null);
    [$rangeSql, $rangeParams] = range_clause($start, $end);

    // Fetch one extra row so we can tell the page the list was cut off.
    $stmt = db()->prepare(
        'SELECT d.deposit_id, d.deposit_volume, d.deposit_weight, d.deposited_at, f.affiliation_name
           FROM deposit d
           JOIN bin b ON b.bin_id = d.bin_id
           LEFT JOIN donor_deposit e ON e.deposit_id = d.deposit_id
           LEFT JOIN donor_accounts a ON a.credential_id = e.donor_id
           LEFT JOIN affiliation f ON f.affiliation_id = a.affiliation_id
          WHERE b.bin_code = ?' . $rangeSql . '
          ORDER BY d.deposited_at DESC, d.deposit_id DESC
          LIMIT ' . (DEPOSIT_LIST_LIMIT + 1)
    );
    $stmt->execute(array_merge([$binCode], $rangeParams));
    $rows = $stmt->fetchAll();

    $truncated = count($rows) > DEPOSIT_LIST_LIMIT;
    $rows      = array_slice($rows, 0, DEPOSIT_LIST_LIMIT);

    json_out([
        'bin_code'  => $binCode,
        'truncated' => $truncated,
        'limit'     => DEPOSIT_LIST_LIMIT,
        'deposits'  => array_map(fn ($r) => [
            'id'           => (int) $r['deposit_id'],
            // The source is the verified donor's affiliation; a detection nobody has verified yet has none.
            'source'       => $r['affiliation_name'] ?? 'Unverified',
            'verified'     => $r['affiliation_name'] !== null,
            'volume_l'     => (float) $r['deposit_volume'],
            'weight_kg'    => (float) $r['deposit_weight'],
            'deposited_at' => $r['deposited_at'],
        ], $rows),
    ]);
});
