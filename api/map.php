<?php
declare(strict_types=1);
require_once __DIR__ . '/../includes/auth.php';

// GET api/map.php?view=logistics|testing -> the points (and routes) for the signed-in role. Read-only.
run_api(function () {
    $user = current_user();
    if ($user === null) {
        json_error('Not signed in.', 401);
    }
    $testing = ($_GET['view'] ?? '') === 'testing';
    $allowed = $testing ? ['admin', 'operator', 'adviser'] : ['admin', 'operator'];
    if (!in_array($user['level'], $allowed, true)) {
        json_error('You cannot see this map.', 403);
    }
    session_write_close();
    $pdo = db();
    $lab = [LAB_LAT, LAB_LNG];
    $points = [['at' => $lab, 'label' => 'Processing lab', 'type' => 'lab']];
    $routes = [];

    if ($testing) {
        // Bins whose oil went into tested batches, through the associative table batch_source.
        $rows = $pdo->query(
            'SELECT b.bin_code, l.latitude, l.longitude, COUNT(DISTINCT t.test_id) AS tests, COUNT(DISTINCT t.tested_batch_id) AS batches
               FROM v_test_record t
               JOIN batch_source s ON s.batch_id = t.tested_batch_id
               JOIN pickup_request p ON p.pickup_id = s.pickup_id
               JOIN bin b ON b.bin_id = p.pickup_bin_id
               JOIN location l ON l.location_id = b.location_id
              GROUP BY b.bin_id, b.bin_code, l.latitude, l.longitude')->fetchAll();
        foreach ($rows as $r) {
            $points[] = ['at' => [(float) $r['latitude'], (float) $r['longitude']], 'type' => 'bin',
                'label' => "{$r['bin_code']}: {$r['tests']} test records on {$r['batches']} batches"];
        }
    } else {
        $rows = $pdo->query(
            "SELECT b.bin_code, l.location_name, l.latitude, l.longitude, p.pickup_code, p.pickup_status
               FROM bin b JOIN location l ON l.location_id = b.location_id
               LEFT JOIN pickup_request p ON p.pickup_bin_id = b.bin_id AND p.pickup_status IN ('scheduled','en_route')")->fetchAll();
        foreach ($rows as $r) {
            $at = [(float) $r['latitude'], (float) $r['longitude']];
            $task = $r['pickup_code'] ? " ({$r['pickup_code']}, {$r['pickup_status']})" : '';
            $points[] = ['at' => $at, 'type' => 'bin', 'label' => "{$r['bin_code']} {$r['location_name']}$task"];
            if ($task !== '') {
                $routes[] = ['from' => $at, 'to' => $lab, 'type' => 'inbound', 'label' => "{$r['pickup_code']}: {$r['bin_code']} to lab"];
            }
        }
        $rows = $pdo->query(
            'SELECT r.recipient_name, l.latitude, l.longitude, d.delivery_code, d.status
               FROM recipient r JOIN location l ON l.location_id = r.location_id
               LEFT JOIN delivery_order d ON d.recipient_id = r.recipient_id')->fetchAll();
        foreach ($rows as $r) {
            $at = [(float) $r['latitude'], (float) $r['longitude']];
            $points[] = ['at' => $at, 'type' => 'recipient', 'label' => $r['recipient_name']];
            if ($r['delivery_code'] && !in_array(strtolower($r['status']), ['delivered', 'cancelled'], true)) {
                $routes[] = ['from' => $lab, 'to' => $at, 'type' => 'outbound', 'label' => "{$r['delivery_code']}: lab to {$r['recipient_name']}"];
            }
        }
    }
    json_out(['points' => $points, 'routes' => $routes]);
});
