<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/predictions.php';
require_once __DIR__ . '/../includes/bins.php';
require_once __DIR__ . '/../includes/sensor.php';

// GET api/bin.php?bin_code=BIN-001  ->  everything the page needs for one bin
run_api(function () {
    require_admin_api();
    session_write_close();
    sync_sensor();

    $binCode = require_bin_code();

    $stmt = db()->prepare(
        'SELECT b.bin_code, b.bin_sensor, b.bin_status, b.bin_capacity,
                b.bin_current_volume, b.bin_current_weight,
                b.bin_current_moisture, b.bin_temperature,
                l.location_name, l.address, l.latitude, l.longitude
           FROM bin b
           JOIN location l ON l.location_id = b.location_id
          WHERE b.bin_code = ?'
    );
    $stmt->execute([$binCode]);
    $row = $stmt->fetch();

    if (!$row) {
        json_error('Bin not found.', 404);
    }

    $capacity = (float) $row['bin_capacity'];
    $volume   = (float) $row['bin_current_volume'];
    $weight   = (float) $row['bin_current_weight'];
    $moisture = (float) $row['bin_current_moisture']; // percent of the load that is water

    $bin = [
        'id'               => $row['bin_code'],
        'status'           => $row['bin_status'],
        'sensor'           => $row['bin_sensor'],
        'capacity_l'       => $capacity,
        'volume_l'         => $volume,
        'weight_kg'        => $weight,
        'fill_pct'         => fill_percent($volume, $capacity),
        'moisture_pct'     => $moisture,
        'water_content_kg' => round($weight * $moisture / 100, 2),
        'temperature_c'    => (float) $row['bin_temperature'],
        'location'         => [
            'name'    => $row['location_name'],
            'address' => $row['address'],
            'lat'     => (float) $row['latitude'],
            'lng'     => (float) $row['longitude'],
        ],
    ];

    $health = bin_health($bin['status'], $bin['fill_pct']);
    $bin['health']       = $health['key'];
    $bin['health_label'] = $health['label'];

    json_out(['bin' => $bin, 'predicted' => get_predicted_parameters($bin)]);
});
