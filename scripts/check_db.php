<?php
/** Command line: php scripts/check_db.php - checks the connection and that the database is complete. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require_once __DIR__ . '/../includes/db.php';

try {
    $pdo = db();
} catch (PDOException $e) {
    echo 'NOT CONNECTED: ' . $e->getMessage() . "\nStart MySQL and check config/config.php (or config/db.local.php).\n";
    exit(1);
}
echo 'Connected to ' . DB_NAME . ' on ' . DB_HOST . ':' . DB_PORT . ' (' . $pdo->getAttribute(PDO::ATTR_SERVER_VERSION) . ")\n";

// table or view => a column that only the newest version has
$needed = [
    'user_credentials' => 'needs_code', 'donor_accounts' => 'contact_number', 'affiliation' => 'category', 'login_codes' => 'code_hash',
    'test_record' => 'parameter_id', 'standard_parameter' => 'standard_id', 'batch_reagent' => 'reagent_id', 'batch_source' => 'pickup_id',
    'delivery_batch' => 'batch_id', 'batch_stage_log' => 'stage_no', 'team_notification_read' => 'operator_id', 'v_test_record' => 'test_id',
];
$s = $pdo->prepare('SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
$missing = [];
foreach ($needed as $table => $column) {
    $s->execute([$table, $column]);
    if (!$s->fetchColumn()) {
        $missing[] = "{$table}.{$column}";
    }
}
if ($missing) {
    echo 'INCOMPLETE, missing: ' . implode(', ', $missing) . "\nImport database/bioloop_full.sql (new setup) or the newer migrate_*.sql files.\n";
    exit(1);
}
echo "Database is complete.\n";
