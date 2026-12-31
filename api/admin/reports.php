<?php
declare(strict_types=1);
require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/reports_admin.php';

// GET: everything the page shows. POST {action: generate|decide}. GET ?download=ID: the file.
run_api(function () {
    $admin = require_admin_api();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $in = post_input();
        if (($in['action'] ?? '') === 'generate') {
            json_out(['message' => 'Report generated.', 'run' => generate_report($admin['id'], $in)]);
        }
        if (($in['action'] ?? '') === 'decide') json_out(['message' => decide_request($admin['id'], $in)]);
        throw new ApiError('Unknown action.');
    }
    session_write_close();
    if (isset($_GET['download'])) {
        $r = rows('SELECT x.run_id, x.file_name, x.file_format, x.expires_at > NOW() live, t.type_key FROM report_run x JOIN report_type t USING (type_id) WHERE x.run_id = ?', [(int) $_GET['download']])[0] ?? null;
        if (!$r || !$r['live'] || !is_file(REPORT_DIR . $r['file_name'])) throw new ApiError('This file is no longer available.', 410);
        db()->prepare('INSERT INTO report_download (run_id, downloaded_by, downloaded_at) VALUES (?,?,NOW())')->execute([$r['run_id'], $admin['id']]);
        header('Content-Type: ' . ['pdf' => 'application/pdf', 'csv' => 'text/csv; charset=utf-8', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'][$r['file_format']]);
        header('Content-Disposition: attachment; filename="bioloop-' . $r['type_key'] . '-' . $r['run_id'] . '.' . $r['file_format'] . '"');
        header('X-Content-Type-Options: nosniff');
        readfile(REPORT_DIR . $r['file_name']);
        exit;
    }
    $s = fn (string $k) => is_string($_GET[$k] ?? '') ? mb_substr(trim((string) ($_GET[$k] ?? '')), 0, 40) : '';
    json_out(reports_state(['q' => $s('q'), 'days' => (int) $s('days'), 'type' => $s('type'), 'by' => (int) $s('by'), 'status' => $s('status'), 'page' => (int) $s('page'), 'sel' => (int) $s('sel')]));
});
