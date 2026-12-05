<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

const DEPOSIT_LIST_LIMIT = 200;

// GET api/deposit_list.php?bin_id=BIN-001&range=30d|week|today|all|custom[&from=YYYY-MM-DD&to=YYYY-MM-DD]
run_api(function () {
    require_admin_api();
    session_write_close();

    $binId = require_bin_id();
    [$start, $end] = resolve_range((string) ($_GET['range'] ?? '30d'), $_GET['from'] ?? null, $_GET['to'] ?? null);
    [$rangeSql, $rangeParams] = range_clause($start, $end);

    // Fetch one extra row so we can tell the page the list was cut off.
    $stmt = db()->prepare(
        'SELECT deposit_id, deposit_source, deposit_volume, deposit_weight, deposited_at
           FROM deposit
          WHERE deposited_bin_id = ?' . $rangeSql . '
          ORDER BY deposited_at DESC, deposit_id DESC
          LIMIT ' . (DEPOSIT_LIST_LIMIT + 1)
    );
    $stmt->execute(array_merge([$binId], $rangeParams));
    $rows = $stmt->fetchAll();

    $truncated = count($rows) > DEPOSIT_LIST_LIMIT;
    $rows      = array_slice($rows, 0, DEPOSIT_LIST_LIMIT);

    json_out([
        'bin_id'    => $binId,
        'truncated' => $truncated,
        'limit'     => DEPOSIT_LIST_LIMIT,
        'deposits'  => array_map(fn ($r) => [
            'id'           => (int) $r['deposit_id'],
            'source'       => $r['deposit_source'],
            'volume_l'     => (float) $r['deposit_volume'],
            'weight_kg'    => (float) $r['deposit_weight'],
            'deposited_at' => $r['deposited_at'],
        ], $rows),
    ]);
});
