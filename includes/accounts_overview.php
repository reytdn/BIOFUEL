<?php
/** Overview tab of Accounts & Billing. Uses $all, $bills, $due, $open and $peso from accounts.php. */
$month = date('Y-m-01'); $last30 = date('Y-m-d', strtotime('-30 days'));
$quarter = date('Y-') . sprintf('%02d-01', intdiv(date('n') - 1, 3) * 3 + 1);
$join = 'FROM delivery_item i JOIN delivery_order o USING(delivery_id)';
$m = $all("SELECT COUNT(*) n, COALESCE(SUM(i.liters),0) l, COALESCE(SUM(i.liters*i.unit_price),0) t $join WHERE o.scheduled_date >= ?", [$month])[0];
$exQ = $all('SELECT COALESCE(SUM(amount),0) t FROM expense WHERE spent_on >= ?', [$quarter])[0]['t'];
$cost = $all('SELECT c.category_name name, COALESCE(SUM(e.amount),0) t FROM expense_category c LEFT JOIN expense e ON e.category_id=c.category_id AND e.spent_on >= ? GROUP BY c.category_id, c.category_name', [$last30]);
$total = array_sum(array_column($cost, 't'));
$litres = (float)$all("SELECT COALESCE(SUM(i.liters),0) l $join WHERE o.scheduled_date >= ?", [$last30])[0]['l'];
$per = fn ($n) => $litres > 0 ? $peso($n / $litres) : '—';
$recent = $all("SELECT o.delivery_code code, o.delivery_id, r.recipient_name buyer, SUM(i.liters) l, SUM(i.liters*i.unit_price) t,
  (SELECT GROUP_CONCAT(b.batch_code SEPARATOR ', ') FROM delivery_batch d JOIN batch b USING(batch_id) WHERE d.delivery_id=o.delivery_id) batch
  $join JOIN recipient r USING(recipient_id) GROUP BY o.delivery_id, o.delivery_code, r.recipient_name, o.scheduled_date ORDER BY o.scheduled_date DESC LIMIT 4");
$status = [];
foreach ($bills as $b) foreach (explode(', ', $b['Sale']) as $code) $status[$code] = $b['Status'];
$blends = [];
foreach ($all("SELECT REPLACE(p.product_name,'Blend ','') name, MAX(p.price_per_liter) price, COALESCE(SUM(IF(o.delivery_id IS NULL,0,i.liters)),0) l, COALESCE(SUM(IF(o.delivery_id IS NULL,0,i.liters*i.unit_price)),0) t
  FROM product p LEFT JOIN delivery_item i USING(product_id) LEFT JOIN delivery_order o ON o.delivery_id=i.delivery_id AND o.scheduled_date >= ? GROUP BY name", [$last30]) as $p) $blends[$p['name']] = $p;
$pill = fn ($s) => '<span class="pill s-' . h($s) . '">' . h($s) . '</span>';
?>
<div class="ov">
<div>
  <div class="kpi">
  <?php foreach ([['Unit sales', $m['n'], 'sold this month'], ['Revenue', $peso($m['t']), number_format($m['l']) . ' L sold'], ['Receivables', $peso($due), count($open) . ' unpaid statements'], ['Expenses', $peso($exQ), 'spent this quarter']] as [$k, $val, $sub]) echo '<div class="box">', h($k), '<b>', h((string)$val), '</b>', h($sub), '</div>'; ?>
  </div>
  <section class="box"><h2>Production cost</h2>
    <span class="big"><?= h($per($total)) ?></span><small><?= h($peso($total) . ' cost ÷ ' . number_format($litres) . ' L (sold, last 30 days)') ?></small>
    <div class="scroll"><table><tr><th>Expenses</th><th>Total cost</th><th>Per liter</th><th>% of total</th></tr>
    <?php foreach ($cost as $c) echo '<tr><td>', h($c['name']), '</td><td>', h($peso($c['t'])), '</td><td>', h($per($c['t'])), '</td><td>', $total > 0 ? round($c['t'] / $total * 100, 1) : 0, '%</td></tr>'; ?>
    <tr><th>Total production cost</th><th><?= h($peso($total)) ?></th><th><?= h($per($total)) ?></th><th><?= $total > 0 ? 100 : 0 ?>%</th></tr></table></div>
  </section>
</div>
<div>
  <section class="box"><header><h2>Recent sales</h2><a href="?tab=sales">See Sales</a></header>
    <div class="scroll"><table><tr><th>Sale ID</th><th>Batch</th><th>Buyer</th><th>Volume</th><th>Amount</th><th>Payment status</th></tr>
    <?php foreach ($recent as $r) echo '<tr><td>', h($r['code']), '</td><td>', h($r['batch'] ?? '—'), '</td><td>', h($r['buyer']), '</td><td>', number_format($r['l'], 1), ' L</td><td>', h($peso($r['t'])), '</td><td>', $pill($status[$r['code']] ?? 'Unbilled'), '</td></tr>';
    if (!$recent) echo '<tr><td colspan="6">No sales yet.</td></tr>'; ?></table></div>
  </section>
  <div class="duo">
    <section class="box"><h2>Price per liter</h2>
      <div class="seg">
      <?php foreach (['B100', 'B20', 'B10', 'B5'] as $n) if (isset($blends[$n])) { $p = $blends[$n]; $c = ($n === 'B100' && $litres > 0) ? $total / $litres : null; $pct = (int)substr($n, 1);
        echo '<button type="button" data-blend="', h(json_encode([$peso($p['price']), "selling price for $n", $c === null ? '—' : $peso($c), $c === null ? '—' : $peso($p['price'] - $c), $pct === 100 ? '100% Biodiesel' : "$pct% Biodiesel, " . (100 - $pct) . '% Diesel', number_format($p['l']) . ' L', $peso($p['t'])])), '">', h($n), '</button>'; } ?>
      </div>
      <span class="big" data-v="0"></span><small data-v="1"></small>
      <div class="pair"><span>Cost per liter<b data-v="2"></b></span><span>Margin per liter<b data-v="3"></b></span></div>
      <div class="pair"><span>Components<b data-v="4"></b></span></div>
      <div class="pair"><span>Sold (30 days)<b data-v="5"></b></span><span>Revenue<b data-v="6"></b></span></div>
    </section>
    <section class="box"><header><h2>Billing statements</h2><a href="?tab=billing">See Billing</a></header>
      <small>Receivables: <?= h($peso($due)) ?></small>
      <table><?php foreach (array_slice($bills, 0, 6) as $b) echo '<tr><td><a href="?tab=billing&view=', (int)$b['id'], '">', h($b['Statement']), '</a><br><small>', h($b['Buyer']), '</small></td><td>', $pill($b['Status']), '</td><td>', h($peso($b['Amount'])), '</td></tr>';
      if (!$bills) echo '<tr><td>No statements yet.</td></tr>'; ?></table>
    </section>
  </div>
</div>
</div>
