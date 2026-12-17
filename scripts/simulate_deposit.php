<?php
/**
 * Pretends to be the bin's sensor: records a detected deposit (and raises the bin's level), so you can test the
 * whole donor > operator flow without hardware. The real sensor integration will write the same `deposit` row.
 *
 *   php scripts/simulate_deposit.php --bin=BIN-001 --liters=3.5 [--minutes-ago=0]
 *
 * The detection has no donor: it shows as "Unverified" in Bin Monitoring until an operator matches it with a
 * donor's QR scan (Operator > Deposits to verify).
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../includes/db.php';

$opt = [];
foreach (array_slice($argv, 1) as $a) {
    if (preg_match('/^--([a-z-]+)=(.*)$/s', $a, $m)) {
        $opt[$m[1]] = $m[2];
    }
}

$binCode = strtoupper(trim($opt['bin'] ?? ''));
$liters  = is_numeric($opt['liters'] ?? null) ? round((float) $opt['liters'], 2) : 0.0;
$ago     = is_numeric($opt['minutes-ago'] ?? null) ? max(0, (int) $opt['minutes-ago']) : 0;

if ($binCode === '' || $liters < DEPOSIT_MIN_LITERS || $liters > DEPOSIT_MAX_LITERS) {
    fwrite(STDERR, "Usage: php scripts/simulate_deposit.php --bin=BIN-001 --liters=3.5 [--minutes-ago=0]\n"
        . 'Liters must be from ' . DEPOSIT_MIN_LITERS . ' to ' . DEPOSIT_MAX_LITERS . ".\n");
    exit(1);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('SELECT bin_id, bin_capacity, bin_current_volume FROM bin WHERE bin_code = ? FOR UPDATE');
    $stmt->execute([$binCode]);
    $bin = $stmt->fetch();
    if (!$bin) {
        throw new RuntimeException("No bin with code {$binCode}.");
    }

    $pdo->prepare('INSERT INTO deposit (bin_id, deposit_volume, deposited_at) VALUES (?, ?, ?)')
        ->execute([(int) $bin['bin_id'], $liters, date('Y-m-d H:i:s', time() - $ago * 60)]);

    // The sensor's level reading goes up by the same amount (never past the capacity).
    $pdo->prepare('UPDATE bin SET bin_current_volume = LEAST(bin_capacity, bin_current_volume + ?) WHERE bin_id = ?')
        ->execute([$liters, (int) $bin['bin_id']]);

    $pdo->commit();
    echo "Detected {$liters} L in {$binCode}" . ($ago ? " ({$ago} minutes ago)" : '') . ". It is unverified until an operator matches it with a donor's scan.\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
    exit(1);
}
