<?php
/** Sales, Billing and Expenses tabs. Uses $all, $bills, $expenses, $due, $open, $peso, $paid from accounts.php. */
$join = 'FROM delivery_item i JOIN delivery_order o USING(delivery_id) JOIN recipient r USING(recipient_id) JOIN product p USING(product_id)';
$d = fn ($x) => $x ? strtoupper(date('d M Y', strtotime($x))) : '—';
$pill = fn ($s) => '<span class="pill s-' . h($s) . '">' . h($s) . '</span>';
$kpi = function (array $k) { echo '<div class="kpi">'; foreach ($k as [$a, $b, $c]) echo '<div class="box">', h($a), '<b>', h((string)$b), '</b>', h($c), '</div>'; echo '</div>'; };
$sel = function (string $label, string $key, array $vals) { echo '<label>', h($label), '<select data-f="', $key, '"><option value="">All</option>'; foreach (array_unique(array_filter($vals)) as $v) echo '<option>', h($v), '</option>'; echo '</select></label>'; };
$find = fn (string $label) => print('<label>' . h($label) . '<input type="search" data-f="q" placeholder="Search"></label>');
$range = fn () => print('<label>Date range<select data-f="days"><option value="">All time</option><option value="30">Last 30 days</option><option value="90">Last 90 days</option></select></label>');
$row = fn (array $data) => implode('', array_map(fn ($k, $v) => " data-$k=\"" . h((string)$v) . '"', array_keys($data), $data));
$mini = function (string $title, array $head, array $rows) { echo '<section class="box"><h2>', h($title), '</h2><div class="scroll"><table><tr>'; foreach ($head as $c) echo '<th>', h($c), '</th>'; echo '</tr>'; foreach ($rows as $r) { echo '<tr>'; foreach ($r as $c) echo '<td>', h((string)$c), '</td>'; echo '</tr>'; } if (!$rows) echo '<tr><td colspan="', count($head), '">No records yet.</td></tr>'; echo '</table></div></section>'; };
$pager = '<footer><span></span><div><button type="button">‹ Previous</button> <button type="button">Next ›</button></div></footer>';
echo '<div class="ov">';

if ($tab === 'sales') {
    $rows = $all("SELECT o.delivery_code code, o.scheduled_date day, r.recipient_name buyer, p.product_name product, i.liters l, i.liters*i.unit_price t,
      (SELECT GROUP_CONCAT(b.batch_code SEPARATOR ', ') FROM delivery_batch x JOIN batch b USING(batch_id) WHERE x.delivery_id=o.delivery_id) batch,
      (SELECT y.method FROM invoice_line n JOIN payment y USING(invoice_id) WHERE n.delivery_id=o.delivery_id ORDER BY y.payment_id DESC LIMIT 1) method $join ORDER BY o.scheduled_date DESC");
    $l = array_sum(array_column($rows, 'l')); $t = array_sum(array_column($rows, 't'));
    echo '<div>';
    $kpi([['Liters sold', number_format($l) . ' L', count(array_unique(array_column($rows, 'product'))) . ' products'], ['Revenue', $peso($t), 'all time'], ['Average price', $peso($l ? $t / $l : 0), 'per liter'], ['Collected', $peso($paid), ($t > 0 ? round($paid / $t * 100) : 0) . '% of sales']]);
    echo '<section class="box list"><h2>Biodiesel sales</h2><div class="filters">';
    $range(); $sel('Product', 'product', array_column($rows, 'product')); $find('Buyer'); $sel('Payment method', 'method', array_column($rows, 'method'));
    echo '</div><div class="scroll"><table><tr><th>Sale ID</th><th>Date</th><th>Batch</th><th>Buyer</th><th>Product</th><th>Volume</th><th>Amount</th></tr>';
    foreach ($rows as $r) echo '<tr', $row(['date' => $r['day'], 'product' => $r['product'], 'method' => $r['method'], 'q' => $r['buyer']]), '><td>', h($r['code']), '</td><td>', $d($r['day']), '</td><td>', h($r['batch'] ?? '—'), '</td><td class="t">', h($r['buyer']), '</td><td>', h($r['product']), '</td><td>', number_format($r['l']), ' L</td><td>', h($peso($r['t'])), '</td></tr>';
    echo '</table></div>', $pager, '</section></div><div><section class="box"><h2>Revenue</h2>';
    $months = [];
    for ($n = 11; $n >= 0; $n--) $months[date('Y-m', strtotime(date('Y-m-01') . " -$n months"))] = 0;
    foreach ($rows as $r) { $key = substr($r['day'], 0, 7); if (isset($months[$key])) $months[$key] += $r['t']; }
    $max = max(1, max($months)); $pts = []; $x = 15;
    foreach ($months as $key => $val) { $pts[] = "$x," . round(130 - 115 * $val / $max); echo ''; $x += 46; }
    echo '<svg viewBox="0 0 536 155" width="100%"><polygon points="15,130 ', implode(' ', $pts), ' 521,130" fill="#e3ece6"/><polyline points="', implode(' ', $pts), '" fill="none" stroke="#1d4d37" stroke-width="2"/>';
    $x = 15; foreach ($months as $key => $val) { echo '<text x="', $x, '" y="150" font-size="10" text-anchor="middle" fill="#777">', date('M', strtotime("$key-01")), '</text>'; $x += 46; }
    echo '</svg><small>Last 12 months</small></section><div class="duo">';
    $by = function (string $k) use ($rows) { $o = []; foreach ($rows as $r) { $o[$r[$k]] ??= [0, 0, 0]; $o[$r[$k]][0]++; $o[$r[$k]][1] += $r['l']; $o[$r[$k]][2] += $r['t']; } return $o; };
    $prod = []; foreach ($by('product') as $name => [$n, $pl, $pt]) $prod[] = [$name, number_format($pl) . ' L', $peso($pt), round($pl / max($l, 1) * 100, 1) . '%'];
    $buy = []; foreach ($by('buyer') as $name => [$n, $pl, $pt]) $buy[] = [$name, $n, number_format($pl) . ' L', $peso($pt)];
    $mini('Sales by product', ['Product', 'Volume', 'Revenue', 'Share'], $prod); $mini('Revenue by buyer', ['Buyer', 'Orders', 'Volume', 'Revenue'], $buy);
    echo '</div></div>';
}

if ($tab === 'billing') {
    $recent = array_filter($bills, fn ($b) => $b['Issued'] >= date('Y-m-d', strtotime('-30 days')));
    $billed = array_sum(array_column($recent, 'Amount')); $got = array_sum(array_column($recent, 'Paid'));
    $late = array_filter($bills, fn ($b) => $b['Status'] === 'Overdue');
    $view = (int)($_GET['view'] ?? ($bills[0]['id'] ?? 0));
    echo '<div class="wide">';
    $kpi([['Billed (30 days)', $peso($billed), count($recent) . ' statements'], ['Collected', $peso($got), ($billed > 0 ? round($got / $billed * 100) : 0) . '% of billed'], ['Receivables', $peso($due), count($open) . ' unpaid'], ['Overdue', $peso(array_sum(array_map(fn ($b) => $b['Amount'] - $b['Paid'], $late))), count($late) . ' statements']]);
    echo '<section class="box list"><h2>Invoices</h2><div class="filters">';
    $find('Invoice ID'); $range(); $sel('Buyer', 'buyer', array_column($bills, 'Buyer')); $sel('Status', 'status', array_column($bills, 'Status'));
    echo '</div><div class="scroll"><table><tr><th>Invoice ID</th><th>Buyer</th><th>Issued</th><th>Due</th><th>Amount</th><th>Balance</th><th>Status</th></tr>';
    foreach ($bills as $b) echo '<tr', $row(['q' => $b['Statement'], 'date' => $b['Issued'], 'buyer' => $b['Buyer'], 'status' => $b['Status'], 'href' => '?tab=billing&view=' . $b['id']]), $b['id'] == $view ? ' class="sel"' : '', '><td>', h($b['Statement']), '</td><td class="t">', h($b['Buyer']), '</td><td>', $d($b['Issued']), '</td><td>', $d($b['Due']), '</td><td>', h($peso($b['Amount'])), '</td><td>', h($peso($b['Amount'] - $b['Paid'])), '</td><td>', $pill($b['Status']), '</td></tr>';
    echo '</table></div>', $pager, '</section></div><div>';
    foreach ($bills as $b) if ($b['id'] == $view) {
        $bal = $b['Amount'] - $b['Paid'];
        echo '<section class="box"><header><h2>', h($b['Statement']), '</h2>', $pill($b['Status']), '</header><small>Due ', $d($b['Due']), '</small><div class="pair"><span>Buyer<b>', h($b['Buyer']), '</b></span><span>Issued<b>', $d($b['Issued']), '</b></span><span>Amount<b>', h($peso($b['Amount'])), '</b></span><span>Balance<b>', h($peso($bal)), '</b></span></div><table><tr><th>Item</th><th>Qty</th><th>Price/L</th><th>Amount</th></tr>';
        foreach ($all("SELECT p.product_name n, i.liters l, i.unit_price u $join JOIN invoice_line x ON x.delivery_id=o.delivery_id WHERE x.invoice_id=?", [$view]) as $i) echo '<tr><td>', h($i['n']), '</td><td>', number_format($i['l']), ' L</td><td>', h($peso($i['u'])), '</td><td>', h($peso($i['l'] * $i['u'])), '</td></tr>';
        echo '</table><h3>Payments</h3>';
        $pays = $all('SELECT paid_on, method, amount FROM payment WHERE invoice_id=? ORDER BY paid_on', [$view]);
        foreach ($pays as $y) echo '<p>', $d($y['paid_on']), ' · ', h($y['method']), ' · ', h($peso($y['amount'])), '</p>';
        if (!$pays) echo '<p><small>No payments received.</small></p>';
        if (round($bal, 2) > 0) echo '<form method="post" class="pay" action="accounts.php?tab=billing&view=', $view, '"><input type="hidden" name="csrf" value="', h(csrf_token()), '"><input type="hidden" name="type" value="payment"><input type="hidden" name="statement" value="', $view, '"><input type="hidden" name="on" value="', date('Y-m-d'), '"><label>Amount received (₱)<input type="number" name="amount" step="0.01" min="0.01" max="', round($bal, 2), '" required></label><label>Method<select name="method"><option value="cash">Cash</option><option value="bank">Bank transfer</option><option value="gcash">GCash</option><option value="check">Check</option></select></label><button class="save">Record</button></form>';
        echo '</section>';
    }
    if (!$bills) echo '<section class="box"><p>No invoice to show.</p></section>';
    echo '</div>';
}

if ($tab === 'expenses') {
    $rows = $all('SELECT e.expense_id id, e.spent_on day, c.category_name cat, e.description note, e.amount t FROM expense e JOIN expense_category c USING(category_id) ORDER BY e.spent_on DESC');
    $last = array_filter($rows, fn ($r) => $r['day'] >= date('Y-m-d', strtotime('-30 days')));
    $total = array_sum(array_column($last, 't')); $cats = [];
    foreach ($last as $r) $cats[$r['cat']] = ($cats[$r['cat']] ?? 0) + $r['t'];
    arsort($cats);
    $l = (float)$all('SELECT COALESCE(SUM(liters),0) l FROM delivery_item i JOIN delivery_order o USING(delivery_id) WHERE o.scheduled_date >= ?', [date('Y-m-d', strtotime('-30 days'))])[0]['l'];
    echo '<div>';
    $kpi([['Total expenses', $peso($total), 'last 30 days'], ['Largest category', ($total > 0 ? round(reset($cats) / $total * 100) : 0) . '%', (string)(key($cats) ?? '—')], ['Entries', count($last), 'last 30 days'], ['Avg cost per liter', $l > 0 ? $peso($total / $l) : '—', 'per liter sold']]);
    echo '<section class="box list"><h2>Expense records</h2><div class="filters">';
    $find('Item or ID'); $range(); $sel('Category', 'category', array_column($rows, 'cat'));
    echo '</div><div class="scroll"><table><tr><th>Expense ID</th><th>Item</th><th>Description</th><th>Date</th><th>Amount</th></tr>';
    foreach ($rows as $r) { $id = 'EXP-' . str_pad($r['id'], 4, '0', STR_PAD_LEFT); echo '<tr', $row(['q' => "$id {$r['cat']} {$r['note']}", 'date' => $r['day'], 'category' => $r['cat']]), '><td>', $id, '</td><td class="t">', h($r['cat']), '</td><td class="t">', h($r['note'] ?: '—'), '</td><td>', $d($r['day']), '</td><td>', h($peso($r['t'])), '</td></tr>'; }
    echo '</table></div>', $pager, '</section></div><div>';
    $month = preg_match('/^\d{4}-\d{2}$/', $_GET['month'] ?? '') ? $_GET['month'] : date('Y-m');
    $in = array_filter($rows, fn ($r) => substr($r['day'], 0, 7) === $month);
    $sum = array_sum(array_column($in, 't'));
    $groups = ['Direct materials' => ['Materials', 'Reagents', 'Transportation'], 'Direct labor' => ['Labor'], 'Manufacturing overhead' => ['Utilities', 'Equipment'], 'Quality control' => ['Lab & Testing']];
    $known = array_merge(...array_values($groups));
    $groups['Other'] = array_diff(array_unique(array_column($rows, 'cat')), $known);
    echo '<section class="box"><header><h2>Statement of expenses</h2><form><input type="hidden" name="tab" value="expenses"><input type="month" name="month" value="', h($month), '" onchange="this.form.submit()"></form></header><table><tr><th>Account</th><th>Amount</th><th>% of total</th></tr>';
    foreach ($groups as $g => $names) { if (!$names) continue; $gt = 0; echo '<tr class="grp"><th colspan="3">', h($g), '</th></tr>';
        foreach ($names as $name) { $a = array_sum(array_column(array_filter($in, fn ($r) => $r['cat'] === $name), 't')); $gt += $a; echo '<tr><td class="t">', h($name), '</td><td>', h($peso($a)), '</td><td></td></tr>'; }
        echo '<tr><th>Total ', h(strtolower($g)), '</th><th>', h($peso($gt)), '</th><th>', $sum > 0 ? round($gt / $sum * 100, 1) : 0, '%</th></tr>'; }
    echo '<tr><th>Total expenses</th><th>', h($peso($sum)), '</th><th>', $sum > 0 ? 100 : 0, '%</th></tr></table></section></div>';
}
echo '</div>';
