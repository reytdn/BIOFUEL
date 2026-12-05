<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';

/**
 * POST api/pickup_request.php   (JSON body)
 *   { "bin_id": "BIN-001", "priority": "standard|high|urgent",
 *     "scheduled_time": "2026-12-03T17:00", "instructions": "optional text" }
 *
 * STATUS: validated and ready, but it will NOT touch the database while
 * PICKUP_WRITES_ENABLED is false (config/config.php).
 */
run_api(function () {
    $admin = require_admin_api();

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        json_error('Use POST.', 405);
    }
    if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        json_error('Invalid security token. Reload the page and try again.', 403);
    }

    $in = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($in)) {
        json_error('Request body must be JSON.', 400);
    }

    /* ---------- validate ---------- */
    $binId = strtoupper(trim((string) ($in['bin_id'] ?? '')));
    if (!preg_match('/^[A-Z0-9-]{1,10}$/', $binId)) {
        json_error('A valid bin_id is required.', 422);
    }

    $priority = (string) ($in['priority'] ?? 'standard');
    if (!in_array($priority, ['standard', 'high', 'urgent'], true)) {
        json_error('Priority must be standard, high or urgent.', 422);
    }

    $raw       = (string) ($in['scheduled_time'] ?? '');
    $scheduled = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw);
    if (!$scheduled || $scheduled->format('Y-m-d\TH:i') !== $raw) {
        json_error('Preferred collection time is not a valid date and time.', 422);
    }
    if ($scheduled < new DateTimeImmutable('-5 minutes')) {
        json_error('Preferred collection time is in the past.', 422);
    }

    $instructions = trim((string) ($in['instructions'] ?? ''));
    if (mb_strlen($instructions) > 500) {
        json_error('Instructions must be 500 characters or fewer.', 422);
    }

    $requesterId = $admin['id']; // the signed-in admin

    $payload = [
        'bin_id'         => $binId,
        'requester_id'   => $requesterId,
        'priority'       => $priority,
        'scheduled_time' => $scheduled->format('Y-m-d H:i:s'),
        'instructions'   => $instructions !== '' ? $instructions : null,
    ];

    /* ---------- switch ---------- */
    if (!PICKUP_WRITES_ENABLED) {
        json_out([
            'saved'   => false,
            'message' => 'Pickup writes are switched off (PICKUP_WRITES_ENABLED is false). Nothing was saved.',
            'payload' => $payload,
        ], 503);
    }

    /* ---------- prepared queries ---------- */
    $pdo = db();
    $pdo->beginTransaction();

    try {
        // 1. The bin must exist; snapshot its load so the request keeps a record of it.
        $stmt = $pdo->prepare('SELECT bin_current_volume FROM bin WHERE bin_id = ? FOR UPDATE');
        $stmt->execute([$payload['bin_id']]);
        $bin = $stmt->fetch();
        if (!$bin) {
            $pdo->rollBack();
            json_error('Bin not found.', 404);
        }

        // 2. Only one open pickup per bin.
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM pickup_request
              WHERE pickup_bin_id = ? AND pickup_status IN ('scheduled', 'en_route')"
        );
        $stmt->execute([$payload['bin_id']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $pdo->rollBack();
            json_error('This bin already has an open pickup request.', 409);
        }

        // 3. Create the request (status defaults to 'scheduled').
        $stmt = $pdo->prepare(
            'INSERT INTO pickup_request
                    (pickup_bin_id, pickup_requester_id, pickup_priority,
                     pickup_instructions, pickup_scheduled_time, pickup_load_volume)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $payload['bin_id'],
            $payload['requester_id'],
            $payload['priority'],
            $payload['instructions'],
            $payload['scheduled_time'],
            $bin['bin_current_volume'],
        ]);
        $pickupId = (int) $pdo->lastInsertId();

        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_out(['saved' => true, 'pickup_id' => $pickupId, 'payload' => $payload], 201);
});
