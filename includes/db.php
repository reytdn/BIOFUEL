<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/config.php';

date_default_timezone_set(APP_TIMEZONE);

/** Shared PDO connection (created on first use). */
function db(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', DB_HOST, DB_NAME, DB_CHARSET);
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
            PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,   // one statement per query: nothing can be stacked onto it
        ]);
        $pdo->exec("SET time_zone = '" . APP_UTC_OFFSET . "'");
    }

    return $pdo;
}
