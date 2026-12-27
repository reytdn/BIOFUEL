<?php
declare(strict_types=1);

require_once __DIR__ . '/../../includes/auth.php';
require_once __DIR__ . '/../../includes/testing.php';

// Lab report of a test record. POST multipart (id, file) stores it; GET ?id= downloads it. Admins only.
// Files are kept under uploads/lab/ with a random name; .htaccess there blocks direct access.
const LAB_DIR = __DIR__ . '/../../uploads/lab';
const LAB_MAX = 5 * 1024 * 1024;
const LAB_TYPES = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

run_api(function () {
    require_admin_api();
    $id = (int) ($_REQUEST['id'] ?? 0);
    $s  = db()->prepare('SELECT test_code, attached_file FROM test_record WHERE test_id = ?');
    $s->execute([$id]);
    $row = $s->fetch();
    if (!$row) {
        throw new ApiError('That test record no longer exists.', 404);
    }
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $path = $row['attached_file'] ? LAB_DIR . '/' . basename($row['attached_file']) : '';
        if (!$path || !is_file($path)) {
            throw new ApiError('No lab report is attached.', 404);
        }
        $ext = pathinfo($path, PATHINFO_EXTENSION);
        header('Content-Type: ' . array_search($ext, LAB_TYPES, true));
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="' . $row['test_code'] . '.' . $ext . '"');
        readfile($path);
        exit;
    }
    if (!verify_csrf($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) {
        throw new ApiError('Your page expired. Reload it and try again.', 403);
    }
    $f = $_FILES['file'] ?? null;
    if (!$f || $f['error'] !== UPLOAD_ERR_OK || $f['size'] > LAB_MAX) {
        throw new ApiError('Choose a file of up to 5 MB.', 422);
    }
    $type = (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    if (!isset(LAB_TYPES[$type])) {
        throw new ApiError('The lab report must be a PDF, JPG or PNG.', 422);
    }
    $name = bin2hex(random_bytes(16)) . '.' . LAB_TYPES[$type];
    if (!move_uploaded_file($f['tmp_name'], LAB_DIR . '/' . $name)) {
        throw new ApiError('The server could not save the file. Check that uploads/lab is writable.', 500);
    }
    db()->prepare('UPDATE test_record SET attached_file = ?, updated_at = updated_at WHERE test_id = ?')->execute(['uploads/lab/' . $name, $id]);
    json_out(['message' => 'Lab report attached.']);
});
