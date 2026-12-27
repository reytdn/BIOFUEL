<?php
declare(strict_types=1);

/* ---------- JSON responses ---------- */

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    exit;
}

function json_error(string $message, int $status = 400, array $extra = []): void
{
    json_out(['error' => $message] + $extra, $status);
}

/** A rule the user broke ("not enough points"); thrown inside transactions so they roll back. */
class ApiError extends RuntimeException
{
    public function __construct(string $message, public int $status = 422)
    {
        parent::__construct($message);
    }
}

/** Runs $work in a transaction and returns its result. */
function in_transaction(callable $work): mixed
{
    $pdo = db();
    if ($pdo->inTransaction()) {
        return $work($pdo);   // already inside one: the outer call commits or rolls back everything
    }
    $pdo->beginTransaction();
    try {
        $result = $work($pdo);
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/** Wraps an endpoint so database/PHP errors come back as clean JSON. */
function run_api(callable $handler): void
{
    try {
        $handler();
    } catch (ApiError $e) {
        json_error($e->getMessage(), $e->status);
    } catch (PDOException $e) {
        error_log('[BioLoop] ' . $e->getMessage());
        json_error(
            'Database error. Check that MySQL is running and that the database/*.sql files were imported (run php scripts/check_db.php).',
            500,
            APP_DEBUG ? ['detail' => $e->getMessage()] : []
        );
    } catch (Throwable $e) {
        error_log('[BioLoop] ' . $e->getMessage());
        json_error('Something went wrong on the server.', 500, APP_DEBUG ? ['detail' => $e->getMessage()] : []);
    }
}

/** The bin code from ?bin_code=BIN-001 (the readable key; the numeric bin_id is only used inside the database). */
function require_bin_code(): string
{
    $id = $_GET['bin_code'] ?? '';
    if (!is_string($id) || !preg_match('/^[A-Za-z0-9-]{1,10}$/', $id)) {
        json_error('A valid bin_code is required.', 422);
    }
    return strtoupper($id);
}

/* ---------- Date ranges for the toggles ---------- */

function parse_ymd(?string $value): ?DateTimeImmutable
{
    if ($value === null || $value === '') {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return ($d && $d->format('Y-m-d') === $value) ? $d : null;
}

/**
 * Turns a toggle value into [start, end) bounds. Null means "no limit".
 *   today  - since midnight today
 *   week   - since Monday this week
 *   30d    - the last 30 calendar days, today included
 *   all    - everything
 *   custom - from/to dates (YYYY-MM-DD) from the calendar picker, both inclusive
 */
function resolve_range(string $range, ?string $from = null, ?string $to = null): array
{
    $today    = new DateTimeImmutable('today');
    $tomorrow = $today->modify('+1 day');

    switch ($range) {
        case 'today':
            return [$today, $tomorrow];
        case 'week':
            return [$today->modify('monday this week'), $tomorrow];
        case '30d':
            return [$today->modify('-29 days'), $tomorrow];
        case 'all':
            return [null, null];
        case 'custom':
            $start = parse_ymd($from);
            $end   = parse_ymd($to);
            if ($start === null && $end === null) {
                json_error('Pick at least one valid date for a custom range.', 422);
            }
            if ($start !== null && $end !== null && $start > $end) {
                [$start, $end] = [$end, $start];
            }
            return [$start, $end ? $end->modify('+1 day') : null];
        default:
            json_error('Unknown range.', 422);
    }
}

/** Builds the " AND deposited_at ..." part of a query plus its parameters. */
function range_clause(?DateTimeImmutable $start, ?DateTimeImmutable $end): array
{
    $sql    = '';
    $params = [];

    if ($start !== null) {
        $sql      .= ' AND deposited_at >= ?';
        $params[] = $start->format('Y-m-d H:i:s');
    }
    if ($end !== null) {
        $sql      .= ' AND deposited_at < ?';
        $params[] = $end->format('Y-m-d H:i:s');
    }

    return [$sql, $params];
}
