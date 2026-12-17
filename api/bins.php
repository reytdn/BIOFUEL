<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/bins.php';
require_once __DIR__ . '/../includes/sensor.php';

// GET api/bins.php  ->  every bin with its fill level and calculated health
// (used by the bin dropdown on Bin Monitoring and the SmartBins overview on the dashboard)
run_api(function () {
    require_admin_api();
    session_write_close();
    sync_sensor();

    $rows = db()->query(
        'SELECT b.bin_code, b.bin_status, b.bin_capacity, b.bin_current_volume, l.location_name
           FROM bin b
           JOIN location l ON l.location_id = b.location_id
          ORDER BY b.bin_code'
    )->fetchAll();

    json_out(['bins' => array_map(function ($r) {
        $capacity = (float) $r['bin_capacity'];
        $volume   = (float) $r['bin_current_volume'];
        $fill     = fill_percent($volume, $capacity);
        $health   = bin_health($r['bin_status'], $fill);

        return [
            'id'           => $r['bin_code'],
            'status'       => $r['bin_status'],
            'location'     => $r['location_name'],
            'capacity_l'   => $capacity,
            'volume_l'     => $volume,
            'fill_pct'     => $fill,
            'health'       => $health['key'],
            'health_label' => $health['label'],
        ];
    }, $rows)]);
});
