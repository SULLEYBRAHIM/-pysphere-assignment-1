<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$from = date_or(get('from'), date('Y-m-01'));
$to = date_or(get('to'), date('Y-m-d'));
if ($from > $to) [$from, $to] = [$to, $from];
$range = [$from, $to];
$both = [$from, $to, $from, $to];
$in = fn($t) => "$t.created_at>=? AND $t.created_at<? + INTERVAL 1 DAY";

// Sales and refunds as one signed stream of lines. Refunds count on the day they
// happen. Cost comes back only for items returned to the shelf.
$flow = 'SELECT DATE(s.created_at) d, s.user_id, i.medicine_id, i.description, i.qty units, i.line_total-i.tax net, i.tax, i.qty*i.unit_cost cost
    FROM sales s JOIN sale_items i ON i.sale_id=s.id WHERE ' . $in('s') . '
  UNION ALL SELECT DATE(r.created_at), r.user_id, i.medicine_id, i.description, -CAST(ri.qty AS SIGNED), -(ri.amount-ri.tax), -ri.tax, IF(ri.restocked,-(ri.qty*i.unit_cost),0)
    FROM sale_returns r JOIN sale_return_items ri ON ri.return_id=r.id JOIN sale_items i ON i.id=ri.sale_item_id WHERE ' . $in('r');
$cols = 'SUM(units) units, SUM(net) net, SUM(tax) tax, SUM(cost) cost, SUM(net-cost) profit';

$reports = [
    'days' => ['By day', ['Day', 'Units', 'Net sales', 'Tax', 'Cost', 'Gross profit'], fn() => rows("SELECT d, $cols FROM ($flow) f GROUP BY d ORDER BY d", $both)],
    'medicines' => ['By medicine', ['Medicine', 'Units', 'Net sales', 'Tax', 'Cost', 'Gross profit'], fn() => rows("SELECT MAX(description), $cols FROM ($flow) f GROUP BY medicine_id ORDER BY net DESC", $both)],
    'staff' => ['By staff', ['Staff', 'Units', 'Net sales', 'Tax', 'Cost', 'Gross profit'], fn() => rows("SELECT u.full_name, $cols FROM ($flow) f JOIN users u ON u.id=f.user_id GROUP BY u.id, u.full_name ORDER BY net DESC", $both)],
    'payments' => ['By payment', ['Method', 'Received', 'Refunded', 'Kept'], fn() => array_map(fn($r) => [METHODS[$r['method']], $r['received'], $r['refunded'], $r['kept']], rows(
        'SELECT method, SUM(a) received, SUM(b) refunded, SUM(a-b) kept FROM (SELECT p.method, p.amount a, 0 b FROM sale_payments p JOIN sales s ON s.id=p.sale_id WHERE ' . $in('s') . ' UNION ALL SELECT r.method, 0, r.total FROM sale_returns r WHERE ' . $in('r') . ') x GROUP BY method ORDER BY method', $both))],
    'rx' => ['Prescriptions', ['Time', 'Receipt', 'Patient', 'Prescriber', 'Number', 'Medicine', 'Units', 'Approved by'], fn() => rows(
        'SELECT s.created_at, s.txn_no, s.rx_patient, s.rx_prescriber, s.rx_reference, i.description, SUM(i.qty) units, COALESCE(a.full_name,\'\') FROM sales s JOIN sale_items i ON i.sale_id=s.id JOIN medicines m ON m.id=i.medicine_id LEFT JOIN users a ON a.id=s.rx_approved_by WHERE s.rx_patient<>\'\' AND m.rx_required=1 AND ' . $in('s') . ' GROUP BY s.id, s.txn_no, s.created_at, s.rx_patient, s.rx_prescriber, s.rx_reference, i.medicine_id, i.description, a.full_name ORDER BY s.id DESC', $range)],
    'refunds' => ['Refunds', ['Time', 'Refund', 'Sale', 'Items', 'Refunded', 'Method', 'Reason', 'By'], fn() => rows(
        'SELECT r.created_at, r.refund_no, s.txn_no, (SELECT GROUP_CONCAT(CONCAT(ri.qty,\' x \',i.description,IF(ri.restocked,\'\',\' (not restocked)\')) SEPARATOR \', \') FROM sale_return_items ri JOIN sale_items i ON i.id=ri.sale_item_id WHERE ri.return_id=r.id), r.total, r.method, r.reason, u.full_name FROM sale_returns r JOIN sales s ON s.id=r.sale_id JOIN users u ON u.id=r.user_id WHERE ' . $in('r') . ' ORDER BY r.id DESC', $range)],
    'losses' => ['Stock losses', ['Time', 'Medicine', 'Batch', 'Type', 'Units', 'Cost', 'Reason', 'By'], fn() => rows(
        "SELECT v.created_at, TRIM(CONCAT(m.name,' ',m.strength)), b.batch_no, IF(v.type='writeoff','Write-off','Correction'), v.qty_change, -v.qty_change*b.unit_cost, v.note, u.full_name FROM stock_movements v JOIN medicines m ON m.id=v.medicine_id JOIN batches b ON b.id=v.batch_id JOIN users u ON u.id=v.user_id WHERE v.type IN ('writeoff','adjustment') AND " . $in('v') . ' ORDER BY v.id DESC', $range)],
];
$moneyCols = ['Net sales', 'Tax', 'Cost', 'Gross profit', 'Received', 'Refunded', 'Kept'];
$tab = isset($reports[get('tab')]) ? get('tab') : 'days';
[$title, $head, $fetch] = $reports[$tab];
$data = array_map('array_values', $fetch());
if (get('export') === 'csv') send_csv("$tab-$from-to-$to.csv", $head, $data);

$sum = row("SELECT COALESCE(SUM(net),0) net, COALESCE(SUM(tax),0) tax, COALESCE(SUM(net-cost),0) profit FROM ($flow) f", $both);
$stock = row('SELECT COALESCE(SUM(b.qty*b.unit_cost),0) cost, COALESCE(SUM(b.qty*m.sell_price),0) retail FROM batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.qty>0 AND b.expiry_date>CURDATE()');
$link = fn($o) => '?' . e(http_build_query($o + ['tab' => $tab, 'from' => $from, 'to' => $to]));
page_header('Reports', '<a class="btn" href="' . $link(['export' => 'csv']) . '">Export CSV</a>'); ?>
<form class="filters"><input type="hidden" name="tab" value="<?= e($tab) ?>"><?= field('From', 'from', $from, ['type' => 'date']) ?><?= field('To', 'to', $to, ['type' => 'date']) ?><button class="btn">Show</button></form>
<section class="stats">
  <div><span>Net sales</span><strong><?= money($sum['net']) ?></strong><small>after discounts and refunds, before tax</small></div>
  <div><span>Gross profit</span><strong><?= money($sum['profit']) ?></strong><small><?= (float)$sum['net'] > 0 ? number_format($sum['profit'] / $sum['net'] * 100, 1) . '% margin' : 'no sales' ?></small></div>
  <div><span>Tax collected</span><strong><?= money($sum['tax']) ?></strong><small>less tax refunded</small></div>
  <div><span>Sellable stock now</span><strong><?= money($stock['cost']) ?></strong><small>at cost, <?= money($stock['retail']) ?> at retail</small></div>
</section>
<nav class="tabs" aria-label="Report"><?php foreach ($reports as $k => $r): ?><a href="<?= $link(['tab' => $k]) ?>"<?= $k === $tab ? ' class="on" aria-current="page"' : '' ?>><?= e($r[0]) ?></a><?php endforeach ?></nav>
<section class="panel"><h2><?= e($title) ?></h2>
<?php if (!$data): ?><p class="empty">Nothing in these dates.</p><?php else: ?><table><tr><?php foreach ($head as $h): ?><th<?= in_array($h, $moneyCols, true) || $h === 'Units' ? ' class="r"' : '' ?>><?= e($h) ?></th><?php endforeach ?></tr>
<?php foreach ($data as $r): ?><tr><?php foreach ($r as $i => $c): $h = $head[$i]; ?><?= in_array($h, $moneyCols, true) ? '<td class="r">' . money($c) . '</td>' : ($h === 'Units' ? '<td class="r">' . (int)$c . '</td>' : '<td>' . e($c) . '</td>') ?><?php endforeach ?></tr><?php endforeach ?></table><?php endif ?></section>
<?php page_footer();
