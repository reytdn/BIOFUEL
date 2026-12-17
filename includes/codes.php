<?php
declare(strict_types=1);

/**
 * Readable codes with a running number: PU-26-0001, UCO-26-0001, DEL-26-0001, DEP-26-000001, and the number inside
 * account codes (ADM-MR26001). One counter per prefix per year, kept in code_counters.
 *
 * Call these inside a transaction: the counter row stays locked until commit, so two people creating something at the
 * same moment can never get the same number, and a failed insert gives its number back.
 */

require_once __DIR__ . '/db.php';

/** The next number for $prefix in the year $yy (a 2-digit string such as '26'). */
function next_sequence(PDO $pdo, string $prefix, string $yy): int
{
    $pdo->prepare(
        'INSERT INTO code_counters (counter_key, year_code, last_number) VALUES (?, ?, 1)
         ON DUPLICATE KEY UPDATE last_number = last_number + 1'
    )->execute([$prefix, $yy]);

    $stmt = $pdo->prepare('SELECT last_number FROM code_counters WHERE counter_key = ? AND year_code = ?');
    $stmt->execute([$prefix, $yy]);
    return (int) $stmt->fetchColumn();
}

/** 'PU-26-0001' for ('PU', 4), 'DEP-26-000001' for ('DEP', 6). */
function sequence_code(PDO $pdo, string $prefix, int $width): string
{
    $yy = date('y');
    return sprintf('%s-%s-%0' . $width . 'd', $prefix, $yy, next_sequence($pdo, $prefix, $yy));
}
