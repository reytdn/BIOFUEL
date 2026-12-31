<?php
require_once __DIR__ . '/../includes/auth.php';
$admin = require_admin_page();
require_once __DIR__ . '/../includes/db.php';
$q = function (string $sql, array $p = []) { $s = db()->prepare($sql); $s->execute($p); return $s; };
$tabs = ['overview'=>'Overview','sales'=>'Sales','billing'=>'Billing','expenses'=>'Expenses'];
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : 'overview';
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrf_token(), (string)($_POST['csrf'] ?? ''))) { http_response_code(403); exit('Invalid request.'); }
    $pos = function ($v) { $n = filter_var($v, FILTER_VALIDATE_FLOAT); if ($n === false || $n <= 0 || $n > 9999999) throw new InvalidArgumentException('Enter an amount above zero.'); return round($n, 2); };
    $date = function ($v) { $d = DateTime::createFromFormat('!Y-m-d', (string)$v); if (!$d || $d->format('Y-m-d') !== $v) throw new InvalidArgumentException('Enter a valid date.'); return $v; };
    $pdo = db();
    try {
        $pdo->beginTransaction();
        switch ($_POST['type'] ?? '') {
            case 'sale':
                // Lock the delivery, and never change a bill that was already issued.
                $q('SELECT delivery_id FROM delivery_order WHERE delivery_id=? FOR UPDATE', [(int)$_POST['delivery']]);
                if ($q('SELECT 1 FROM invoice_line WHERE delivery_id=? FOR UPDATE', [(int)$_POST['delivery']])->fetch()) throw new InvalidArgumentException('This delivery is already billed.');
                $q('INSERT INTO delivery_item (delivery_id, product_id, liters, unit_price) VALUES (?,?,?,?)',
                   [(int)$_POST['delivery'], (int)$_POST['product'], $pos($_POST['liters']), $pos($_POST['price'])]);
                break;
            case 'billing':
                $ids = array_map('intval', (array)($_POST['deliveries'] ?? []));
                if (!$ids) throw new InvalidArgumentException('Tick at least one sale.');
                $issued = $date($_POST['issued']); $due = $date($_POST['due']);
                if ($due < $issued) throw new InvalidArgumentException('Due date is before the issue date.');
                $in = implode(',', array_fill(0, count($ids), '?'));
                if ($q("SELECT COUNT(DISTINCT recipient_id) FROM delivery_order WHERE delivery_id IN ($in)", $ids)->fetchColumn() != 1) throw new InvalidArgumentException('Tick sales of one buyer only.');
                $q('INSERT INTO invoice (issued_at, due_date) VALUES (?,?)', [$issued, $due]); $inv = $pdo->lastInsertId();
                foreach ($ids as $id) $q('INSERT INTO invoice_line (delivery_id, invoice_id) VALUES (?,?)', [$id, $inv]);
                break;
            case 'payment':
                $sid = (int)$_POST['statement']; $amt = $pos($_POST['amount']); $on = $date($_POST['on']);
                if (!$q('SELECT invoice_id FROM invoice WHERE invoice_id=? FOR UPDATE', [$sid])->fetch()) throw new InvalidArgumentException('Statement not found.');
                $bal = $q('SELECT (SELECT COALESCE(SUM(i.liters*i.unit_price),0) FROM invoice_line l JOIN delivery_item i USING(delivery_id) WHERE l.invoice_id=?) - (SELECT COALESCE(SUM(amount),0) FROM payment WHERE invoice_id=?)', [$sid, $sid])->fetchColumn();
                if ($amt > round($bal, 2)) throw new InvalidArgumentException('Payment is more than the balance.');
                $q('INSERT INTO payment (invoice_id, amount, paid_on, method) VALUES (?,?,?,?)', [$sid, $amt, $on, $_POST['method']]);
                break;
            case 'expense':
                $q('INSERT INTO expense (category_id, amount, spent_on, description) VALUES (?,?,?,?)',
                   [(int)$_POST['category'], $pos($_POST['amount']), $date($_POST['on']), mb_substr(trim($_POST['description'] ?? ''), 0, 150)]);
                break;
            default: throw new InvalidArgumentException('Unknown record type.');
        }
        $pdo->commit();
        header("Location: accounts.php?tab=$tab&saved=1"); exit;
    } catch (InvalidArgumentException $e) { $pdo->rollBack(); $msg = $e->getMessage(); }
      catch (Throwable $e) { $pdo->rollBack(); error_log($e->getMessage()); $msg = 'Could not save. The record may already exist.'; }
}

$all = fn ($sql, $p = []) => $q($sql, $p)->fetchAll(PDO::FETCH_ASSOC);
$peso = fn ($n) => '₱' . number_format((float)$n, 2);
$sales = $q("SELECT o.delivery_code Sale, o.scheduled_date Date, r.recipient_name Buyer, p.product_name Product, i.liters Liters, i.unit_price Price, i.liters*i.unit_price Amount
  FROM delivery_item i JOIN delivery_order o USING(delivery_id) JOIN recipient r USING(recipient_id) JOIN product p USING(product_id) ORDER BY o.scheduled_date DESC")->fetchAll(PDO::FETCH_ASSOC);
$bills = $q("SELECT v.invoice_id id, CONCAT('INV-', LPAD(v.invoice_id,4,'0')) Statement, GROUP_CONCAT(DISTINCT o.delivery_code SEPARATOR ', ') Sale, MIN(r.recipient_name) Buyer, v.issued_at Issued, v.due_date Due,
  SUM(i.liters*i.unit_price) Amount, (SELECT COALESCE(SUM(amount),0) FROM payment WHERE invoice_id=v.invoice_id) Paid
  FROM invoice v JOIN invoice_line l USING(invoice_id) JOIN delivery_order o USING(delivery_id) JOIN recipient r USING(recipient_id) JOIN delivery_item i USING(delivery_id)
  GROUP BY v.invoice_id, v.issued_at, v.due_date ORDER BY v.issued_at DESC")->fetchAll(PDO::FETCH_ASSOC);
foreach ($bills as &$b) { $b['Status'] = round($b['Paid'],2) >= round($b['Amount'],2) ? 'Paid' : ($b['Due'] && $b['Due'] < date('Y-m-d') ? 'Overdue' : 'Pending'); } unset($b);
$expenses = $q('SELECT e.spent_on Date, c.category_name Category, e.description Description, e.amount Amount FROM expense e JOIN expense_category c USING(category_id) ORDER BY e.spent_on DESC')->fetchAll(PDO::FETCH_ASSOC);
$revenue = (float)$q('SELECT COALESCE(SUM(liters*unit_price),0) FROM delivery_item')->fetchColumn();
$liters = (float)$q('SELECT COALESCE(SUM(liters),0) FROM delivery_item')->fetchColumn();
$paid = (float)$q('SELECT COALESCE(SUM(amount),0) FROM payment')->fetchColumn();
$spent = (float)$q('SELECT COALESCE(SUM(amount),0) FROM expense')->fetchColumn();
$open = array_filter($bills, fn ($b) => $b['Status'] !== 'Paid');
$due = array_sum(array_map(fn ($b) => $b['Amount'] - $b['Paid'], $open));

$opts = function (string $sql) use ($q) { foreach ($q($sql)->fetchAll(PDO::FETCH_NUM) as [$v,$t]) echo '<option value="', (int)$v, '">', h($t), '</option>'; };
$form = fn (string $type, string $title) => print('<details name="rec"><summary>'.$title.'</summary><form method="post" action="accounts.php?tab='.h($_GET['tab'] ?? 'overview').'"><input type="hidden" name="csrf" value="'.h(csrf_token()).'"><input type="hidden" name="type" value="'.$type.'">');
$end = '<button class="save">Save record</button></form></details>';
$shellTitle = 'Finances'; $shellActive = 'accounts-finances'; $shellFullMenu = true;
$v = fn (string $p) => $p . '?v=' . filemtime(__DIR__ . '/' . $p);
$today = date('Y-m-d');
?>
<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Sales, Billing &amp; Financial Records - BioLoop</title>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Azeret+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= $v('../assets/css/admin-base.css') ?>"><link rel="stylesheet" href="<?= $v('../assets/css/admin-accounts.css') ?>"></head><body>
<?php require __DIR__ . '/../includes/admin_shell.php'; ?>
<div class="band"><div><p>Admin / Accounts &amp; Billing</p><nav aria-label="Accounts sections">
<?php foreach ($tabs as $k=>$t) echo "<a href=\"?tab=$k\"", $k===$tab ? ' aria-current="page"' : '', ">$t</a>"; ?></nav></div><div class="acts"><button type="button" id="export">Export</button><button type="button" class="new" onclick="rec.showModal()">New Record</button></div></div>
<main class="acc">
<?php if ($msg || isset($_GET['saved'])) echo '<p class="note" role="status">', h($msg ?: 'Record saved.'), '</p>'; ?>
<?php if ($tab==='overview') require __DIR__ . '/../includes/accounts_overview.php'; else require __DIR__ . '/../includes/accounts_tabs.php'; ?>
</main>
<dialog id="rec"><h2>New financial record</h2>
<?php $form('sale','Sale'); ?><label>Delivery<select name="delivery" required><?php $opts("SELECT delivery_id, delivery_code FROM delivery_order WHERE delivery_id NOT IN (SELECT delivery_id FROM invoice_line) ORDER BY delivery_id DESC"); ?></select></label>
<label>Product<select name="product"><?php $opts('SELECT product_id, product_name FROM product'); ?></select></label><label>Liters<input type="number" step="0.01" min="0.01" name="liters" required></label><label>Price per liter<input type="number" step="0.01" min="0.01" name="price" required></label><?= $end ?>
<?php $form('expense','Expense'); ?><label>Category<select name="category"><?php $opts('SELECT category_id, category_name FROM expense_category'); ?></select></label><label>Amount<input type="number" step="0.01" min="0.01" name="amount" required></label><label>Date<input type="date" name="on" value="<?= $today ?>" required></label><label>Description<input name="description" maxlength="150"></label><?= $end ?>
<?php $form('payment','Payment'); ?><label>Statement<select name="statement" required><?php foreach ($open as $b) echo '<option value="', (int)$b['id'], '">', h($b['Sale'].' '.$b['Buyer'].', balance '.$peso($b['Amount']-$b['Paid'])), '</option>'; ?></select></label><label>Amount<input type="number" step="0.01" min="0.01" name="amount" required></label><label>Date<input type="date" name="on" value="<?= $today ?>" required></label><label>Method<select name="method"><option value="cash">Cash</option><option value="bank">Bank transfer</option><option value="gcash">GCash</option><option value="check">Check</option></select></label><?= $end ?>
<?php $form('billing','Billing'); ?><?php foreach ($q('SELECT DISTINCT o.delivery_id, o.delivery_code FROM delivery_order o JOIN delivery_item i USING(delivery_id) LEFT JOIN invoice_line l USING(delivery_id) WHERE l.invoice_id IS NULL')->fetchAll() as $d) echo '<label class="tick"><input type="checkbox" name="deliveries[]" value="', (int)$d['delivery_id'], '">', h($d['delivery_code']), '</label>'; ?><label>Issue date<input type="date" name="issued" value="<?= $today ?>" required></label><label>Due date<input type="date" name="due" required></label><?= $end ?>
<form method="dialog"><button>Cancel</button></form></dialog>
<script src="<?= $v('../assets/js/admin-shell.js') ?>"></script><script src="<?= $v('../assets/js/admin-accounts.js') ?>"></script></body></html>
