<?php
$s = db()->prepare('SELECT created_at, last_login_at FROM user_credentials WHERE credential_id = ?');
$s->execute([$user['id']]);
$cred = $s->fetch();
$date = fn (?string $v, string $f) => $v ? date($f, strtotime($v)) : '-';
$fields = [
    'FULL NAME'   => $user['full_name'],
    'AFFILIATION' => $user['affiliation'],
    'EMAIL'       => $user['email'],
    'ACCOUNT ID'  => $user['code'],
];
?>
  <div class="heading">
    <div><h1>My account</h1><p class="muted">Your profile details.</p></div>
    <div class="heading-actions"><a class="btn soft" href="../change-password.php">Change password</a><a class="btn soft" href="dashboard.php">Back to dashboard</a></div>
  </div>
  <div class="grid two">
    <section class="card">
      <h2>Profile</h2>
      <dl class="fields">
        <?php foreach ($fields as $label => $value): ?><div><dt><?= h($label) ?></dt><dd><?= h($value) ?></dd></div><?php endforeach; ?>
      </dl>
      <p class="muted">To change your name, email or affiliation, contact a BioLoop administrator.</p>
    </section>
    <section class="card dark">
      <span class="label"><?= h(strtoupper($user['level'])) ?> SUMMARY</span>
      <h2><?= h($user['display_name']) ?></h2>
      <ul class="rows">
        <li><span class="grow">Member since</span><b><?= h($date($cred['created_at'], 'M Y')) ?></b></li>
        <li><span class="grow">Last sign-in</span><b><?= h($date($cred['last_login_at'], 'M j, Y g:i A')) ?></b></li>
        <?php if ($user['level'] === 'donor'): ?>
          <li><span class="grow">BioPoints (live)</span><b id="sPoints">–</b></li>
        <?php else: ?>
          <li><span class="grow">Bins and pickups</span><b>Log and update</b></li>
          <li><span class="grow">Batches and tests</span><b>Create and update</b></li>
          <li><span class="grow">System settings</span><b>No access</b></li>
        <?php endif; ?>
      </ul>
    </section>
  </div>
