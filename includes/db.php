<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

date_default_timezone_set(APP_TIMEZONE);

/** Shared PDO connection (created on first use). */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', DB_HOST, DB_PORT, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,   // one statement per query: nothing can be stacked onto it
            PDO::ATTR_TIMEOUT            => 5,           // fail quickly when MySQL is not running
        ]);
        // Same timezone as PHP, and refuse bad or cut-off values instead of silently storing them.
        $pdo->exec("SET time_zone = '" . APP_UTC_OFFSET . "', sql_mode = CONCAT(@@sql_mode, ',STRICT_TRANS_TABLES')");
    }

    return $pdo;
}
