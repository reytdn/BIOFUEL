<?php
declare(strict_types=1);
require_once __DIR__ . '/testing.php';

/** Edits or deletes a test record, keeping the old values and the reason in test_record_history. */
function change_test_record(int $userId, array $in, bool $delete): string
{
    $reason = trim((string) ($in['reason'] ?? ''));
    if ($reason === '' || mb_strlen($reason) > 255) {
        throw new ApiError('Give a reason (up to 255 characters).', 422);
    }
    $new = [];
    if (!$delete) {
        foreach (['test_parameter' => 80, 'test_unit' => 20, 'limit_unit' => 20, 'test_method' => 80, 'test_standard' => 40] as $col => $max) {
            $new[$col] = trim((string) ($in[$col] ?? ''));
            if ($new[$col] === '' || mb_strlen($new[$col]) > $max) {
                throw new ApiError('Fill in every field (check the length).', 422);
            }
        }
        foreach (['test_result', 'test_limit'] as $col) {
            if (!is_numeric($in[$col] ?? '') || abs((float) $in[$col]) >= 1e7) {
                throw new ApiError('Result and limit must be numbers.', 422);
            }
            $new[$col] = round((float) $in[$col], 4);
        }
        $new['test_category']   = (string) ($in['test_category'] ?? '');
        $new['limit_type']      = (string) ($in['limit_type'] ?? '');
        $new['biodiesel_blend'] = $new['test_category'] === 'Feedstock' ? null : (string) ($in['biodiesel_blend'] ?? '');
        if (!in_array($new['test_category'], TEST_CATEGORIES, true) || !isset(TEST_LIMIT_TYPES[$new['limit_type']])
            || ($new['biodiesel_blend'] !== null && !in_array($new['biodiesel_blend'], TEST_BLENDS, true))) {
            throw new ApiError('Choose a valid category, blend and limit type.', 422);
        }
    }

    return in_transaction(function (PDO $pdo) use ($userId, $in, $delete, $reason, $new) {
        $s = $pdo->prepare('SELECT * FROM test_record WHERE test_id = ? FOR UPDATE');
        $s->execute([(int) ($in['test_id'] ?? 0)]);
        $old = $s->fetch();
        if (!$old) {
            throw new ApiError('That test record no longer exists.', 404);
        }
        $id = (int) $old['test_id'];
        $snapshot = $old;
        if ($delete) {
            $r = $pdo->prepare('SELECT author_id, body, created_at FROM test_remark WHERE test_id = ?');
            $r->execute([$id]);
            $snapshot['remarks'] = $r->fetchAll();
        }
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('INSERT INTO test_record_history (test_id, action, reason, snapshot, changed_by, changed_at) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$id, $delete ? 'delete' : 'edit', $reason, json_encode($snapshot), $userId, $now]);
        if ($delete) {
            $pdo->prepare('DELETE FROM test_remark WHERE test_id = ?')->execute([$id]);
            $pdo->prepare('DELETE FROM test_record WHERE test_id = ?')->execute([$id]);
            return $old['test_code'] . ' deleted.';
        }
        $b = $pdo->prepare('SELECT batch_id FROM batch WHERE batch_code = ?');
        $b->execute([(string) ($in['batch_code'] ?? '')]);
        $new['tested_batch_id'] = $b->fetchColumn();
        $day = DateTime::createFromFormat('!Y-m-d', (string) ($in['date'] ?? ''));
        if (!$new['tested_batch_id'] || !$day || $day->format('Y-m-d') > date('Y-m-d')) {
            throw new ApiError('Choose a batch and a date that is not in the future.', 422);
        }
        $new['created_at'] = $day->format('Y-m-d') . substr($old['created_at'], 10);
        $new['updated_at'] = $now;
        // Column names come from the fixed lists above, never from the request.
        $set = implode(', ', array_map(fn ($c) => "$c = ?", array_keys($new)));
        $pdo->prepare("UPDATE test_record SET $set WHERE test_id = ?")->execute([...array_values($new), $id]);
        return $old['test_code'] . ' saved as a new version.';
    });
}

function test_history(int $testId): array
{
    $s = db()->prepare('SELECT action, reason, snapshot, changed_at FROM test_record_history WHERE test_id = ? ORDER BY history_id DESC');
    $s->execute([$testId]);
    return $s->fetchAll();
}
