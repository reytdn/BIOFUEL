<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

// GET api/deposit_total.php?bin_code=BIN-001&range=today|week|30d|all   ->  "Total Deposit" tile
run_api(function () {
    require_admin_api();
    session_write_close();

    $binCode = require_bin_code();
    [$start, $end] = resolve_range((string) ($_GET['range'] ?? 'today'), $_GET['from'] ?? null, $_GET['to'] ?? null);
    [$rangeSql, $rangeParams] = range_clause($start, $end);

    $stmt = db()->prepare(
        'SELECT COALESCE(SUM(d.deposit_weight), 0) AS total_weight,
                COALESCE(SUM(d.deposit_volume), 0) AS total_volume,
                COUNT(*)                           AS deposit_count
           FROM deposit d
           JOIN bin b ON b.bin_id = d.bin_id
          WHERE b.bin_code = ?' . $rangeSql
    );
    $stmt->execute(array_merge([$binCode], $rangeParams));
    $row = $stmt->fetch();

    json_out([
        'bin_code'        => $binCode,
        'total_weight_kg' => (float) $row['total_weight'],
        'total_volume_l'  => (float) $row['total_volume'],
        'deposit_count'   => (int) $row['deposit_count'],
    ]);
});
