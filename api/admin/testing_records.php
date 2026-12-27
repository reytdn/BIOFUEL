<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/testing_admin.php';

// GET ?view=records|batches|config|activity|meta|batch|history   Read-only, admins only.
run_api(function () {
    $user = require_admin_api();
    session_write_close();   // polling must not hold the session lock

    $s = fn (string $k, int $max = 80) => is_string($_GET[$k] ?? '') ? mb_substr(trim((string) ($_GET[$k] ?? '')), 0, $max) : '';
    $f = [
        'q' => $s('q', 40), 'days' => (int) $s('days'), 'category' => $s('category'), 'status' => $s('status'), 'bin' => $s('bin'),
        'standard' => $s('standard'), 'area' => $s('area'), 'page' => (int) $s('page') ?: 1,
    ];
    $view = $s('view');
    $data = match ($view) {
        'batches'  => admin_batches($f),
        'config'   => config_list($f),
        'activity' => admin_activity($f),
        'meta'     => testing_meta(),
        'batch'    => batch_detail((int) $s('id')),
        'history'  => ['history' => entity_history(in_array($s('area'), ['record', 'batch', 'config'], true) ? $s('area') : 'record', (int) $s('id'), $s('code', 130))],
        default    => testing_records($f['q'], $f['days'], $f['category'], $f['status'], $f['page'], $user['id']),
    };
    // list views also carry the figures for the summary cards
    if (!in_array($view, ['meta', 'batch', 'history'], true)) {
        $data['summary'] = testing_summary();
    }
    json_out($data);
});
