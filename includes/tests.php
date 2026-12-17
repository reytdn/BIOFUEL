<?php
declare(strict_types=1);

/**
 * Test results (Testing Records). The screening rules live here so the pages, the API and the dashboard agree.
 *
 * Feedstock: FFA up to 2%            -> pass (straight to base processing)
 *            FFA 2% to 5%            -> acid_step (acid esterification first; dry the oil again if water is above 0.05%)
 *            FFA above 5%            -> quarantine
 *            water above 0.05%       -> quarantine when the FFA alone would have passed
 * B100:      viscosity 1.9-6.0 mm2/s and flash point at least 101 C -> pass, otherwise fail
 * Blend:     measured share within +/-2 points of the target (B33 = 33%) -> pass, otherwise fail
 */

const TEST_STAGES   = ['feedstock' => 'Feedstock', 'b100' => 'B100 quality', 'blend' => 'Blend check'];
const TEST_OUTCOMES = [
    'pending'    => ['Pending', 'warn'],
    'pass'       => ['Pass', ''],
    'acid_step'  => ['Acid step', 'warn'],
    'quarantine' => ['Quarantine', 'bad'],
    'fail'       => ['Fail', 'bad'],
];

/** @return array{outcome: string, title: string, text: string} */
function screen_feedstock(float $ffa, ?float $water): array
{
    $wet = $water !== null && $water > WATER_MAX_PCT;
    if ($ffa > FFA_ACID_MAX_PCT) {
        return ['outcome' => 'quarantine', 'title' => 'Quarantine the batch',
                'text' => 'FFA is above 5%. This oil is not suitable for the standard process. Set it aside and ask the Admin what to do.'];
    }
    if ($ffa > FFA_DIRECT_MAX_PCT) {
        $text = 'FFA is between 2% and 5%. Run acid esterification (H₂SO₄ catalyst, methanol excess, 60 °C, 60 minutes) before the main reaction.';
        return ['outcome' => 'acid_step', 'title' => 'Acid esterification required',
                'text' => $text . ($wet ? ' Water is above 0.05%, so dry the oil again first.' : '')];
    }
    if ($wet) {
        return ['outcome' => 'quarantine', 'title' => 'Too much water',
                'text' => 'Water is above 0.05%. Dry the oil and test it again before it goes to base processing.'];
    }
    return ['outcome' => 'pass', 'title' => 'Ready for base processing', 'text' => 'FFA is 2% or less and water is within limits. The batch can go straight to the base-catalysed reaction.'];
}

function screen_test(array $t): array
{
    if ($t['outcome'] === 'pending') {
        return ['outcome' => 'pending', 'title' => 'Waiting for a result', 'text' => 'Enter the titration result to screen this batch.'];
    }
    if ($t['stage'] === 'feedstock') {
        return screen_feedstock((float) $t['ffa_pct'], $t['water_pct'] === null ? null : (float) $t['water_pct']);
    }
    if ($t['stage'] === 'b100') {
        return $t['outcome'] === 'pass'
            ? ['outcome' => 'pass', 'title' => 'B100 meets the limits', 'text' => 'Viscosity and flash point are within the limits. The batch can go to blending.']
            : ['outcome' => 'fail', 'title' => 'B100 is out of limits', 'text' => 'Viscosity or flash point is outside the limits. Do not blend this batch until it is reviewed.'];
    }
    return $t['outcome'] === 'pass'
        ? ['outcome' => 'pass', 'title' => 'Blend verified', 'text' => 'The blend ratio is within tolerance of the target.']
        : ['outcome' => 'fail', 'title' => 'Blend out of tolerance', 'text' => 'The measured ratio is more than 2 points from the target. Adjust the blend and test again.'];
}

/** What the "Key result" and "Pass criteria" columns show. @return array{0: string, 1: string} */
function test_summary(array $t): array
{
    switch ($t['stage']) {
        case 'feedstock':
            return [$t['outcome'] === 'pending' ? '—' : 'FFA ' . rtrim(rtrim(number_format((float) $t['ffa_pct'], 2), '0'), '.') . '%', 'FFA ≤ 2%'];
        case 'b100':
            return ['Visc ' . (float) $t['viscosity'] . ' • Flash ' . (float) $t['flash_point'] . ' °C', '1.9–6.0 • ≥ 101 °C'];
        default:
            return ['B' . (int) $t['blend_target'] . ' ratio ' . (float) $t['blend_ratio'] . '%', 'Within ±2%'];
    }
}

/** Creates the waiting feedstock test for a batch that just reached FFA screening (once). */
function ensure_pending_feedstock_test(PDO $pdo, int $batchId): void
{
    $s = $pdo->prepare("SELECT 1 FROM test_result WHERE batch_id = ? AND stage = 'feedstock' LIMIT 1");
    $s->execute([$batchId]);
    if ($s->fetchColumn()) {
        return;
    }
    $code = sequence_code($pdo, 'TEST', 4);
    $pdo->prepare("INSERT INTO test_result (test_code, batch_id, stage, outcome, created_at) VALUES (?, ?, 'feedstock', 'pending', ?)")
        ->execute([$code, $batchId, now_sql()]);
    $b = $pdo->prepare('SELECT batch_code FROM batch WHERE batch_id = ?');
    $b->execute([$batchId]);
    notify_team('tests', $code . ' needs an FFA result', $b->fetchColumn() . ' is waiting for titration.', 'test-pending:' . $code);
}

/**
 * Saves a result for a batch. A waiting feedstock test is filled in; anything else becomes a new test.
 * $v keys: ffa, water, acid_value, visual, viscosity, flash_point, blend_target, blend_ratio, notes
 */
function record_test(int $operatorId, int $batchId, string $stage, array $v): string
{
    if (!isset(TEST_STAGES[$stage])) {
        throw new ApiError('Choose a test stage.', 422);
    }
    return in_transaction(function (PDO $pdo) use ($operatorId, $batchId, $stage, $v) {
        $s = $pdo->prepare('SELECT batch_code, stage FROM batch WHERE batch_id = ? FOR UPDATE');
        $s->execute([$batchId]);
        $batch = $s->fetch();
        if (!$batch) {
            throw new ApiError('Choose a batch.', 422);
        }
        $num = function (string $key, float $min, float $max, string $label, bool $required = true) use ($v): ?float {
            $raw = $v[$key] ?? '';
            if ($raw === '' || $raw === null) {
                if ($required) {
                    throw new ApiError("Enter {$label}.", 422);
                }
                return null;
            }
            if (!is_numeric($raw) || (float) $raw < $min || (float) $raw > $max) {
                throw new ApiError("{$label} must be from {$min} to {$max}.", 422);
            }
            return (float) $raw;
        };

        $row = ['ffa' => null, 'water' => null, 'acid' => null, 'visual' => null, 'visc' => null, 'flash' => null, 'target' => null, 'ratio' => null];
        if ($stage === 'feedstock') {
            $row['ffa']   = $num('ffa', 0, 100, 'the FFA (%)');
            $row['water'] = $num('water', 0, 100, 'the water content (%)', false);
            $row['acid']  = $num('acid_value', 0, 200, 'the acid value', false) ?? round($row['ffa'] * 2, 2);
            $visual       = (string) ($v['visual'] ?? '');
            $row['visual'] = in_array($visual, ['clear', 'cloudy', 'dark'], true) ? $visual : null;
            $outcome      = screen_feedstock($row['ffa'], $row['water'])['outcome'];
        } elseif ($stage === 'b100') {
            $row['visc']  = $num('viscosity', 0, 100, 'the viscosity');
            $row['flash'] = $num('flash_point', 0, 400, 'the flash point');
            $outcome      = ($row['visc'] >= VISCOSITY_MIN && $row['visc'] <= VISCOSITY_MAX && $row['flash'] >= FLASH_POINT_MIN_C) ? 'pass' : 'fail';
        } else {
            $row['target'] = (int) $num('blend_target', 1, 100, 'the blend target');
            $row['ratio']  = $num('blend_ratio', 0, 100, 'the measured ratio (%)');
            $outcome       = abs($row['ratio'] - $row['target']) <= BLEND_TOLERANCE_PCT ? 'pass' : 'fail';
        }
        $notes = trim((string) ($v['notes'] ?? ''));
        if (mb_strlen($notes) > 255) {
            throw new ApiError('Notes can be up to 255 characters.', 422);
        }

        // A waiting feedstock test for this batch is the row we fill in.
        $existing = null;
        if ($stage === 'feedstock') {
            $q = $pdo->prepare("SELECT test_id, test_code FROM test_result WHERE batch_id = ? AND stage = 'feedstock' AND outcome = 'pending' ORDER BY test_id LIMIT 1 FOR UPDATE");
            $q->execute([$batchId]);
            $existing = $q->fetch() ?: null;
        }
        $now = now_sql();
        if ($existing) {
            $testId = (int) $existing['test_id'];
            $code   = $existing['test_code'];
            $pdo->prepare('UPDATE test_result SET outcome = ?, notes = ?, entered_by = ?, entered_at = ? WHERE test_id = ?')
                ->execute([$outcome, $notes ?: null, $operatorId, $now, $testId]);
        } else {
            $code = sequence_code($pdo, 'TEST', 4);
            $pdo->prepare('INSERT INTO test_result (test_code, batch_id, stage, outcome, notes, entered_by, entered_at, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
                ->execute([$code, $batchId, $stage, $outcome, $notes ?: null, $operatorId, $now, $now]);
            $testId = (int) $pdo->lastInsertId();
        }

        // What was measured goes in the table for this kind of test.
        if ($stage === 'feedstock') {
            $pdo->prepare('INSERT INTO feedstock_test (test_id, ffa_pct, water_pct, acid_value, visual) VALUES (?, ?, ?, ?, ?)')
                ->execute([$testId, $row['ffa'], $row['water'], $row['acid'], $row['visual']]);
            $pdo->prepare('UPDATE batch SET updated_at = ? WHERE batch_id = ?')->execute([$now, $batchId]);   // the batch's FFA is read from this test (v_batch_ffa)
        } elseif ($stage === 'b100') {
            $pdo->prepare('INSERT INTO b100_test (test_id, viscosity, flash_point) VALUES (?, ?, ?)')->execute([$testId, $row['visc'], $row['flash']]);
        } else {
            $pdo->prepare('INSERT INTO blend_test (test_id, blend_target, blend_ratio) VALUES (?, ?, ?)')->execute([$testId, $row['target'], $row['ratio']]);
        }

        $label = TEST_OUTCOMES[$outcome][0];
        $detail = $stage === 'feedstock' ? sprintf('FFA %s%% • linked to %s', rtrim(rtrim(number_format($row['ffa'], 2), '0'), '.'), $batch['batch_code'])
            : ($stage === 'b100' ? sprintf('Visc %s • Flash %s °C • linked to %s', $row['visc'] + 0, $row['flash'] + 0, $batch['batch_code'])
            : sprintf('B%d ratio %s%% • linked to %s', $row['target'], $row['ratio'] + 0, $batch['batch_code']));
        log_activity($operatorId, 'tests', 'Saved ' . $code, $detail);
        if ($outcome === 'acid_step' || $outcome === 'quarantine' || $outcome === 'fail') {
            notify_team('tests', $code . ': ' . $label, $batch['batch_code'] . ' needs attention before it moves on.', 'test-result:' . $code);
        } elseif ($stage !== 'feedstock') {
            notify_team('batches', $batch['batch_code'] . ' passed ' . strtolower(TEST_STAGES[$stage]) . ' checks', 'Waiting for the next stage.', 'test-result:' . $code);
        }
        return $code . ' saved and linked to ' . $batch['batch_code'] . '.';
    });
}

function request_technical_review(int $operatorId, int $testId): string
{
    return in_transaction(function (PDO $pdo) use ($operatorId, $testId) {
        $s = $pdo->prepare('SELECT t.test_code, t.outcome, t.review_requested_at, b.batch_code FROM test_result t JOIN batch b ON b.batch_id = t.batch_id WHERE t.test_id = ? FOR UPDATE');
        $s->execute([$testId]);
        $t = $s->fetch();
        if (!$t) {
            throw new ApiError('Test not found.', 404);
        }
        if ($t['outcome'] === 'pending') {
            throw new ApiError('Enter the result before asking for a review.', 409);
        }
        if ($t['review_requested_at'] !== null) {
            throw new ApiError('A technical review was already requested for this test.', 409);
        }
        $pdo->prepare('UPDATE test_result SET review_requested_at = ? WHERE test_id = ?')->execute([now_sql(), $testId]);
        log_activity($operatorId, 'tests', 'Requested review of ' . $t['test_code'], $t['batch_code']);
        notify_team('tests', 'Technical review requested', $t['test_code'] . ' (' . $t['batch_code'] . ') is waiting for the adviser.', 'test-review:' . $t['test_code']);
        return 'Technical review requested for ' . $t['test_code'] . '.';
    });
}
