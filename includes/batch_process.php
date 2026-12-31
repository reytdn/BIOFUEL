<?php
declare(strict_types=1);

/**
 * Operator: record how a batch was processed (appearance, the two steps with their reagents, biodiesel and glycerol yield).
 * Writes the same tables as the admin's Testing Records > Batches form (write_batch_process()), and leaves the same
 * audit_log version so the Admin sees who changed what. The Admin alone sets the clearance, date and source.
 */

require_once __DIR__ . '/testing_admin.php';

/** Current values for the "Record process" window, keyed like the form fields. */
function batch_process_values(int $batchId): array
{
    $d = batch_detail($batchId);
    $keys = ['appearance', 'biodiesel', 'glycerol'];
    foreach (BATCH_STEPS as $x => $step) {
        foreach (array_keys(STEP_FIELDS) as $k) {
            $keys[] = "{$x}_$k";
        }
        foreach (['catalyst', 'alcohol'] as $kind) {
            array_push($keys, "{$x}_$kind", "{$x}_{$kind}_amt");
        }
    }
    $out = [];
    foreach ($keys as $k) {
        $out[$k] = $d[$k] ?? '';
        if (is_float($out[$k]) || is_int($out[$k])) {
            $out[$k] = trim_decimal((string) $out[$k]);
        }
    }
    return $out;
}

function reagent_choices(): array
{
    $out = ['catalyst' => [], 'alcohol' => []];
    foreach (rows_of('SELECT reagent_name, reagent_kind FROM reagent ORDER BY reagent_id') as $r) {
        $out[$r['reagent_kind']][] = $r['reagent_name'];
    }
    return $out;
}

function save_batch_process(int $operatorId, string $code, array $in): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $code, $in) {
        $b = row_of('SELECT batch_id FROM batch WHERE batch_code = ? FOR UPDATE', [$code]);
        if (!$b) {
            throw new ApiError('Batch not found.', 404);
        }
        $id  = (int) $b['batch_id'];
        $old = batch_detail($id);
        if ($old['clearance'] === 'released') {
            throw new ApiError("$code is released, so its process record is closed. Ask the Admin to change it.", 409);
        }
        write_batch_process($pdo, $id, $in);
        $before = batch_values($old);
        $after  = batch_values(batch_detail($id));
        if ($before == $after) {
            throw new ApiError('Nothing was changed.', 422);
        }
        $pdo->prepare('UPDATE batch SET updated_at = ? WHERE batch_id = ?')->execute([date('Y-m-d H:i:s'), $id]);   // an Admin form left open will ask to reload
        audit($operatorId, 'batch', $id, $code, 'edit', 'Process recorded by the operator', $before, $after);
        log_activity($operatorId, 'batches', 'Recorded process for ' . $code, 'Steps and yield');
        return "Process saved for $code.";
    });
}
