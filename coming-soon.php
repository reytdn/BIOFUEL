<?php
require_once __DIR__ . '/includes/auth.php';

try {
    $user = require_user_page('');
} catch (PDOException $e) {
    http_response_code(500);
    exit('Cannot reach the database.');
}
$roleName = ucfirst($user['level']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>BioLoop</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/auth.css">
</head>
<body class="holding">
  <main class="holding-card">
    <span class="holding-avatar" aria-hidden="true"><?= h($user['initials']) ?></span>
    <h1>Hi, <?= h($user['first_name']) ?></h1>
    <p class="holding-sub">You are signed in as <?= h($user['affiliation']) ?> (<?= h($roleName) ?>).</p>
    <p class="holding-text">Your <?= h(strtolower($roleName)) ?> workspace is not available yet. It will appear here once it is built.</p>
    <p class="holding-id"><?= h($user['code']) ?> &middot; <?= h($user['email']) ?></p>
    <form method="post" action="logout.php">
      <input type="hidden" name="csrf" value="<?= h(csrf_token()) ?>">
      <button type="submit" class="btn-primary">Log out</button>
    </form>
  </main>
</body>
</html>
