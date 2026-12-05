<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/roles.php';

start_session();
$target = 'login.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && verify_csrf((string) ($_POST['csrf'] ?? ''))) {
    $level = (string) ($_SESSION['level'] ?? '');
    if (isset(login_roles()[$level])) {
        $target = 'login.php?role=' . $level;   // back to the login page they came from
    }
    destroy_session();
}
header('Location: ' . $target);
exit;
