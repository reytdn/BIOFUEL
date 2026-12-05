<?php
require_once __DIR__ . '/includes/auth.php';

try {
    $user = current_user();
    header('Location: ' . ($user ? ROLE_HOME[$user['level']] : 'login.php'));
} catch (PDOException $e) {
    header('Location: login.php');   // login.php shows the database error
}
exit;
