<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/logistics_admin.php';

// GET api/admin/logistics.php  ->  delivery orders, stats and batches waiting for release (same data the operators use)
run_api(function () {
    require_admin_api();
    session_write_close();
    json_out(admin_logistics_state());
});
