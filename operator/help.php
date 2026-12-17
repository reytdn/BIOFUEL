<?php
require_once __DIR__ . '/../includes/operator_page.php';
$guides = [
  ['clipboard', 'How to log a pickup', 'Open Bin Monitoring, choose the bin and confirm the collected weight. The oil then waits in Pickup history until you put it in a batch.'],
  ['flask', 'How to enter an FFA result', 'When a batch reaches FFA screening a feedstock test appears in Testing Records. Titrate a sample, then enter the result to link it to the batch.'],
  ['truck', 'How to create a delivery order', 'In Logistics choose New order, pick inbound (a bin to the hub) or outbound (a released batch to a pilot recipient), then the date.'],
  ['lock', 'Reactor safety', 'Work only with a faculty adviser present. Wear full PPE.'],
];
$title = 'Help and guides'; $active = ''; $scripts = ['operator-pages.js'];
require __DIR__ . '/../includes/portal_top.php';
?>
  <div class="heading"><div><h1>Help and guides</h1><p class="muted">Quick guides for the things you do every day.</p></div><div class="heading-actions"><a class="btn soft" href="dashboard.php">Back to dashboard</a></div></div>
  <div class="help-grid">
    <?php foreach ($guides as [$ic, $t, $body]): ?><section class="card"><div class="row"><?= icon_box($ic) ?><span class="grow"><h2><?= h($t) ?></h2></span></div><p class="muted"><?= h($body) ?></p></section><?php endforeach; ?>
  </div>
  <section class="card"><h2>Contact your admin</h2>
    <p class="muted"><?= SUPPORT_EMAIL !== '' || SUPPORT_PHONE !== '' ? h(trim(SUPPORT_EMAIL . ' ' . SUPPORT_PHONE)) : 'Contact details are not set up yet. An administrator can add them in config/config.php.' ?></p>
  </section>
<?= page_data(['page' => 'help']) ?>
<?php require __DIR__ . '/../includes/portal_bottom.php'; ?>
