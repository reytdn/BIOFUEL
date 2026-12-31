<?php
/** Read-only analytics queries. Request values are whitelisted, then bound as parameters. */
require_once __DIR__ . '/db.php';

const AN_TABS = ['overview'=>'Overview','bins'=>'Bin Monitoring','testing'=>'Batch Testing','donors'=>'Donor Data','logistics'=>'Logistics','sales'=>'Sales & Revenue'];

function an_q(string $sql, array $p = []): array { $s = db()->prepare($sql); $s->execute($p); return $s->fetchAll(PDO::FETCH_NUM); }
function an_one(string $sql, array $p = []) { return an_q($sql, $p)[0][0] ?? 0; }
function an_n($v, int $d = 0): string { return number_format((float) $v, $d); }
function an_pct($a, $b): string { return $b > 0 ? round($a / $b * 100) . '%' : '—'; }

function an_data(string $tab, int $days, string $grp): array
{
    $from = $days ? date('Y-m-d', strtotime("-$days days")) : '1970-01-01';
    $f = [$from];
    // Only these fixed strings ever reach the SQL text.
    $fmt = ['hour'=>'%H:00','day'=>'%b %d','week'=>'%a','month'=>'%b %Y','year'=>'%Y'][$grp] ?? '%b %Y';
    $series = fn (string $col, string $val, string $src) => an_q("SELECT DATE_FORMAT($col,'$fmt') k, $val FROM $src AND $col >= ? GROUP BY k ORDER BY ".($grp === 'week' ? "MIN(DAYOFWEEK($col))" : "MIN($col)"), [$from]);
    $passed = "((t.limit_type='max' AND t.test_result<=t.test_limit) OR (t.limit_type='min' AND t.test_result>=t.test_limit))";
    $tests = "FROM test_record t JOIN test_parameter p USING(parameter_id) WHERE t.recorded_at >= ?";
    $rates = fn () => an_q("SELECT p.parameter_name, ROUND(AVG($passed)*100) $tests GROUP BY p.parameter_id, p.parameter_name ORDER BY 1", $f);
    $yield = "SUM(bp.biodiesel_kg)/SUM(s.l*0.915)*100";
    $yieldSrc = "batch b JOIN batch_profile bp USING(batch_id) JOIN (SELECT batch_id, SUM(liters) l FROM batch_source GROUP BY batch_id) s USING(batch_id) WHERE bp.biodiesel_kg IS NOT NULL";
    $avgYield = fn () => an_n(an_one("SELECT $yield FROM $yieldSrc AND b.created_at >= ?", $f)) . '%';
    [$dep, $kg, $active] = an_q("SELECT COUNT(*), COALESCE(SUM(d.deposit_volume*0.915),0), COUNT(DISTINCT dd.donor_id) FROM donor_deposit dd JOIN deposit d USING(deposit_id) WHERE dd.status='verified' AND d.deposited_at >= ?", $f)[0];
    $repeat = an_one("SELECT COUNT(*) FROM (SELECT donor_id FROM donor_deposit WHERE status='verified' AND scanned_at >= ? GROUP BY donor_id HAVING COUNT(*)>1) x", $f);
    $redeemed = an_one("SELECT COUNT(*) FROM reward_claim WHERE status='claimed' AND created_at >= ?", $f);
    [$pk, $pkDone, $pkOn] = an_q("SELECT COUNT(*), COALESCE(SUM(pickup_status='collected'),0), COALESCE(SUM(pickup_status='collected' AND DATE(pickup_collected_time)<=DATE(pickup_scheduled_time)),0) FROM pickup_request WHERE pickup_requested_at >= ?", $f)[0];
    [$dl, $dlDone, $dlOn, $mins] = an_q("SELECT COUNT(*), COALESCE(SUM(status='delivered'),0), COALESCE(SUM(status='delivered' AND DATE(delivered_at)<=scheduled_date),0), AVG(TIMESTAMPDIFF(MINUTE,in_transit_at,delivered_at)) FROM delivery_order WHERE created_at >= ?", $f)[0];
    $revenue = fn () => an_one("SELECT COALESCE(SUM(i.liters*i.unit_price),0) FROM delivery_item i JOIN delivery_order o USING(delivery_id) WHERE o.status='delivered' AND o.delivered_at >= ?", $f);
    $k = []; $p = [];

    switch ($tab) {
    case 'overview':
        $k = [['UCO collected', an_n($kg).' kg', 'verified deposits'], ['Average FAME yield', $avgYield(), 'per batch'],
              ['Batch passing rate', an_n(an_one("SELECT AVG($passed)*100 $tests", $f)).'%', 'all test categories'],
              ['On-time deliveries', an_pct($dlOn,$dlDone), 'of delivered'], ['Revenue', '₱'.an_n($revenue()), 'delivered orders'],
              ['Average UCO donation', an_n($dep ? $kg/$dep : 0, 2).' kg', 'per donor deposit']];
        $p = [['t'=>'line','title'=>'Collection & resulting yield','rows'=>$series('d.deposited_at', 'ROUND(SUM(d.deposit_volume*0.915),1)', 'deposit d WHERE 1'), 'note'=>'UCO collected (kg) per period', 'link'=>'testing'],
              ['t'=>'meters','title'=>'Pass rates','side'=>1,'rows'=>$rates()],
              ['t'=>'list','title'=>'Donor engagement','side'=>1,'rows'=>[['Active donors',$active],['Regular depositors',an_pct($repeat,$active)],['Rewards redeemed',$redeemed]]],
              ['t'=>'meters','title'=>'Logistics efficiency','side'=>1,'rows'=>[['On-time pickups',$pkDone?round($pkOn/$pkDone*100):0],['On-time deliveries',$dlDone?round($dlOn/$dlDone*100):0],['Completion',$pk+$dl?round(($pkDone+$dlDone)/($pk+$dl)*100):0]]]];
        break;
    case 'bins':
        [$on, $all, $fill] = an_q("SELECT SUM(bin_status='online'), COUNT(*), AVG(bin_current_volume/NULLIF(bin_capacity,0))*100 FROM bin")[0];
        [$n, $w] = an_q("SELECT COUNT(*), COALESCE(SUM(deposit_volume*0.915),0) FROM deposit WHERE deposited_at >= ?", $f)[0];
        $gap = an_one("SELECT AVG(g) FROM (SELECT DATEDIFF(MAX(pickup_collected_time),MIN(pickup_collected_time))/NULLIF(COUNT(*)-1,0) g FROM pickup_request WHERE pickup_status='collected' AND pickup_collected_time >= ? GROUP BY pickup_bin_id) x", $f);
        $k = [['Bins online', ($on??0)." of $all", ($all-$on).' not online'], ['Average fill level', an_n($fill).'%', 'across all bins'], ['UCO collected', an_n($w).' kg', "$n deposits"], ['Average pickup interval', an_n($gap,1), 'days between pickups']];
        $p = [['t'=>'line','title'=>'UCO collection trend','toggle'=>['hour'=>'Hourly','day'=>'Daily','month'=>'Monthly'],'rows'=>$series('deposited_at','ROUND(SUM(deposit_volume*0.915),1)','deposit WHERE 1')],
              ['t'=>'heat','title'=>'Deposits by day and time','side'=>1,'rows'=>an_q("SELECT WEEKDAY(deposited_at), HOUR(deposited_at) DIV 4, COUNT(*) FROM deposit WHERE deposited_at >= ? GROUP BY 1,2", $f)],
              ['t'=>'table','title'=>'Deposits by bin','side'=>1,'head'=>['Bin','Deposits','kg','Avg kg'],'rows'=>an_q("SELECT b.bin_code, COUNT(d.deposit_id), ROUND(COALESCE(SUM(d.deposit_volume*0.915),0),1), ROUND(COALESCE(AVG(d.deposit_volume*0.915),0),1) FROM bin b LEFT JOIN deposit d ON d.bin_id=b.bin_id AND d.deposited_at >= ? GROUP BY b.bin_id, b.bin_code ORDER BY b.bin_code", $f)]];
        break;
    case 'testing':
        [$tested, $nt, $np, $clear] = an_q("SELECT COUNT(DISTINCT t.tested_batch_id), COUNT(*), COALESCE(SUM($passed),0), AVG(DATEDIFF(t.recorded_at,b.created_at)) FROM test_record t JOIN batch b ON b.batch_id=t.tested_batch_id WHERE t.recorded_at >= ?", $f)[0];
        $k = [['Batches tested', $tested, 'in range'], ['Pass rate', an_pct($np,$nt), "$np of $nt tests"], ['Tests recorded', $nt, ($nt-$np).' failing'], ['Average conversion', $avgYield(), 'UCO to FAME'], ['Average time to test', an_n($clear,1).' days', 'from batch creation']];
        $p = [['t'=>'line','title'=>'FAME conversion yield (%)','rows'=>an_q("SELECT b.batch_code, ROUND($yield,1) FROM $yieldSrc AND b.created_at >= ? GROUP BY b.batch_id, b.batch_code ORDER BY b.batch_id", $f)],
              ['t'=>'donut','title'=>'Clearance','side'=>1,'rows'=>an_q("SELECT CASE WHEN x.decision='rejected' THEN 'Rejected' WHEN x.decision='on_hold' THEN 'On hold' WHEN EXISTS(SELECT 1 FROM delivery_batch v WHERE v.batch_id=b.batch_id) THEN 'Released' ELSE 'In process' END k, COUNT(*) FROM batch b LEFT JOIN batch_decision x USING(batch_id) WHERE b.created_at >= ? GROUP BY k", $f)],
              ['t'=>'scatter','title'=>'Starting FFA vs output yield','side'=>1,'rows'=>an_q("SELECT AVG(t.test_result), $yield/1 FROM test_record t JOIN test_parameter p USING(parameter_id) JOIN (SELECT b.batch_id, bp.biodiesel_kg, s.l FROM $yieldSrc) y ON y.batch_id=t.tested_batch_id JOIN batch_profile bp ON bp.batch_id=y.batch_id JOIN (SELECT batch_id, SUM(liters) l FROM batch_source GROUP BY batch_id) s ON s.batch_id=y.batch_id WHERE p.batch_field='ffa' AND t.recorded_at >= ? GROUP BY y.batch_id", $f)],
              ['t'=>'meters','title'=>'Pass rate by parameter','rows'=>$rates()]];
        break;
    case 'donors':
        $k = [['Active donors', $active, 'verified deposits'], ['Regular depositors', an_pct($repeat,$active), '2+ deposits'], ['UCO collected', an_n($kg).' kg', "$dep deposits"], ['Rewards redeemed', $redeemed, 'claimed']];
        $p = [['t'=>'line','title'=>'Donations (deposits)','toggle'=>['month'=>'Monthly','year'=>'Yearly'],'rows'=>$series('scanned_at','COUNT(*)',"donor_deposit WHERE status='verified'")],
              ['t'=>'donut','title'=>'Donors by type','side'=>1,'rows'=>an_q("SELECT CONCAT(UCASE(LEFT(a.category,1)),SUBSTRING(a.category,2)), COUNT(*) FROM donor_accounts d JOIN affiliation a USING(affiliation_id) GROUP BY a.category")],
              ['t'=>'list','title'=>'Reward points','side'=>1,'rows'=>[['Issued', an_n(an_one("SELECT SUM(delta) FROM point_ledger WHERE delta>0 AND created_at >= ?", $f))], ['Deducted', an_n(an_one("SELECT -SUM(delta) FROM point_ledger WHERE delta<0 AND created_at >= ?", $f))]]],
              ['t'=>'table','title'=>'Top donors','side'=>1,'head'=>['Donor','Deposits','kg'],'rows'=>an_q("SELECT CONCAT(a.first_name,' ',a.last_name), COUNT(*), ROUND(SUM(d.deposit_volume*0.915),1) w FROM donor_deposit dd JOIN deposit d USING(deposit_id) JOIN donor_accounts a ON a.credential_id=dd.donor_id WHERE dd.status='verified' AND d.deposited_at >= ? GROUP BY a.credential_id, a.first_name, a.last_name ORDER BY w DESC LIMIT 5", $f)]];
        break;
    case 'logistics':
        $liters = an_one("SELECT SUM(v.liters) FROM delivery_batch v JOIN delivery_order o USING(delivery_id) WHERE o.status='delivered' AND o.delivered_at >= ?", $f);
        $k = [['Pickups', $pk, an_pct($pkOn,$pkDone).' on time'], ['Deliveries', $dl, "$dlDone delivered"], ['Confirmed', an_pct($dlDone,$dl), ($dl-$dlDone).' pending'], ['Average delivery time', an_n($mins).' min', 'lab to recipient'], ['Volume delivered', an_n($liters).' L', 'in range']];
        $t = ['week'=>'Week','month'=>'Month'];
        $p = [['t'=>'bars','title'=>'Pickups','toggle'=>$t,'rows'=>$series('pickup_requested_at','COUNT(*)','pickup_request WHERE 1')],
              ['t'=>'donut','title'=>'Pickup status','side'=>1,'rows'=>an_q("SELECT REPLACE(pickup_status,'_',' '), COUNT(*) FROM pickup_request WHERE pickup_requested_at >= ? GROUP BY pickup_status", $f)],
              ['t'=>'bars','title'=>'Deliveries','toggle'=>$t,'rows'=>$series('created_at','COUNT(*)','delivery_order WHERE 1')],
              ['t'=>'donut','title'=>'Delivery status','side'=>1,'rows'=>an_q("SELECT REPLACE(status,'_',' '), COUNT(*) FROM delivery_order WHERE created_at >= ? GROUP BY status", $f)]];
        break;
    case 'sales':
        $rev = $revenue(); $exp = an_one("SELECT COALESCE(SUM(amount),0) FROM expense WHERE spent_on >= ?", $f);
        // Outstanding = each invoice total minus what has been paid on it.
        [$due, $nd] = an_q("SELECT COALESCE(SUM(x.total-x.paid),0), COUNT(*) FROM (SELECT
            (SELECT COALESCE(ROUND(SUM(i.liters*i.unit_price),2),0) FROM invoice_line l JOIN delivery_item i USING(delivery_id) WHERE l.invoice_id=v.invoice_id) total,
            (SELECT COALESCE(SUM(amount),0) FROM payment WHERE invoice_id=v.invoice_id) paid
            FROM invoice v WHERE v.issued_at >= ?) x WHERE x.total > x.paid", $f)[0];
        $sold = an_one("SELECT SUM(i.liters) FROM delivery_item i JOIN delivery_order o USING(delivery_id) WHERE o.status='delivered' AND o.delivered_at >= ?", $f);
        $k = [['Revenue', '₱'.an_n($rev), 'delivered orders'], ['Expenses', '₱'.an_n($exp), 'total spent'], ['Net', ($rev<$exp?'-':'').'₱'.an_n(abs($rev-$exp)), $rev<$exp?'below breakeven':'above breakeven'], ['Outstanding', '₱'.an_n($due), "$nd unpaid statements"], ['Cost per liter', '₱'.an_n($sold>0?$exp/$sold:0,2), 'per liter sold']];
        $p = [['t'=>'line','title'=>'Revenue & expenses','toggle'=>['month'=>'Monthly','year'=>'Yearly'],'rows'=>$series('o.delivered_at','SUM(i.liters*i.unit_price)',"delivery_item i JOIN delivery_order o USING(delivery_id) WHERE o.status='delivered'"),'rows2'=>$series('spent_on','SUM(amount)','expense WHERE 1')],
              ['t'=>'table','title'=>'Products','side'=>1,'head'=>['Product','Orders','₱ per liter','Revenue'],'rows'=>an_q("SELECT p.product_name, COUNT(o.delivery_id), p.price_per_liter, COALESCE(SUM(IF(o.delivery_id IS NULL,0,i.liters*i.unit_price)),0) FROM product p LEFT JOIN delivery_item i USING(product_id) LEFT JOIN delivery_order o ON o.delivery_id=i.delivery_id AND o.status='delivered' AND o.delivered_at >= ? GROUP BY p.product_id, p.product_name, p.price_per_liter", $f)]];
        break;
    }
    return ['kpis'=>$k, 'panels'=>$p];
}
