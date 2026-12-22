<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$id = (int)get('id');
$canRefund = $u['role'] !== 'cashier';
if (is_post()) {
    if (!$canRefund) { http_response_code(403); exit('Only a pharmacist or administrator can refund.'); }
    try {
        $keys = fn($k) => is_array($_POST[$k] ?? null) ? array_keys($_POST[$k]) : [];
        // Ticked means "back to stock", so what arrives unticked is the damaged list.
        $damaged = array_values(array_diff($keys('qty'), $keys('restock')));
        $rid = return_sale($id, post('all') === '1' ? null : (is_array($_POST['qty'] ?? null) ? $_POST['qty'] : []), $damaged, post('method'), post('reason'), $u);
        $r = row('SELECT refund_no, total FROM sale_returns WHERE id=?', [$rid]);
        flash("{$r['refund_no']}: " . money($r['total']) . ' refunded and taken off the books.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect("sale.php?id=$id");
}
$s = row('SELECT s.*, u.full_name, c.name customer, a.full_name approver FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN users a ON a.id=s.rx_approved_by WHERE s.id=?', [$id]);
if (!$s || (!$canRefund && $s['user_id'] != $u['id'])) { flash('That sale was not found.', 'err'); redirect('sales.php'); }
$items = rows('SELECT i.*, b.batch_no, b.expiry_date, m.name, m.strength, m.form, m.unit, m.image, m.category_id FROM sale_items i JOIN batches b ON b.id=i.batch_id JOIN medicines m ON m.id=i.medicine_id WHERE i.sale_id=? ORDER BY i.id', [$id]);
$returns = rows('SELECT r.*, u.full_name FROM sale_returns r JOIN users u ON u.id=r.user_id WHERE r.sale_id=? ORDER BY r.id', [$id]);
$left = array_sum(array_map(fn($i) => $i['qty'] - $i['returned_qty'], $items));
$refunded = array_sum(array_map(fn($r) => cents($r['total']), $returns));
$pic = fn($i) => med_thumb(['id' => $i['medicine_id']] + $i);
page_header($s['txn_no'], '<a class="btn" href="receipt.php?id=' . $id . '" target="_blank" rel="noopener">Print receipt</a>'); ?>
<section class="panel"><p><?= e(date('j M Y, H:i', strtotime($s['created_at']))) ?>, sold by <?= e($s['full_name']) ?> to <?= e($s['customer'] ?: 'a walk-in customer') ?>.</p>
<?php if ($s['rx_patient'] !== ''): ?><p><span class="tag rx">Rx</span> Patient <?= e($s['rx_patient']) ?>, prescribed by <?= e($s['rx_prescriber']) ?><?= $s['rx_reference'] !== '' ? ', number ' . e($s['rx_reference']) : '' ?><?= $s['approver'] ? '. Approved by ' . e($s['approver']) : '' ?>.</p><?php endif ?>
<table><tr><th></th><th>Item</th><th>Batch</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Discount</th><th class="r">Tax</th><th class="r">Paid</th><th class="r">Returned</th></tr>
<?php foreach ($items as $i): ?><tr><td class="pic"><?= $pic($i) ?></td><td><?= e($i['description']) ?></td><td><?= e($i['batch_no']) ?></td><td class="r"><?= (int)$i['qty'] ?></td><td class="r"><?= money($i['unit_price']) ?></td><td class="r"><?= money($i['discount']) ?></td><td class="r"><?= money($i['tax']) ?></td><td class="r"><?= money($i['line_total']) ?></td><td class="r"><?= (int)$i['returned_qty'] ?: '' ?></td></tr><?php endforeach ?>
<tr><th colspan="7">Total paid</th><th class="r"><?= money($s['total']) ?></th><th></th></tr>
<?php if ($refunded): ?><tr><th colspan="7">Refunded</th><th class="r">-<?= money(dec($refunded)) ?></th><th></th></tr><tr><th colspan="7">Kept</th><th class="r"><?= money(dec(cents($s['total']) - $refunded)) ?></th><th></th></tr><?php endif ?></table></section>
<?php if ($returns): ?><section class="panel"><h2>Refunds</h2><table><tr><th>Refund ID</th><th>Time</th><th>By</th><th>Reason</th><th>Method</th><th class="r">Amount</th><th></th></tr>
<?php foreach ($returns as $r): ?><tr><td><?= e($r['refund_no']) ?></td><td><?= e(substr($r['created_at'], 0, 16)) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['reason']) ?></td><td><?= e(METHODS[$r['method']]) ?></td><td class="r"><?= money($r['total']) ?></td><td class="r"><a href="receipt.php?refund=<?= (int)$r['id'] ?>" target="_blank" rel="noopener">Print</a></td></tr><?php endforeach ?></table></section><?php endif ?>
<?php if ($canRefund && $left): ?>
<form method="post" class="panel" data-confirm="Record this refund? The money comes off your drawer and today's sales. It cannot be undone."><h2>Refund items</h2><?= csrf_field() ?>
<p>Items go back into inventory. Untick "Back to stock" for anything opened or damaged, so it isn't sold again.</p>
<table><tr><th></th><th>Item</th><th>Batch</th><th class="r">Can return</th><th>Return</th><th>Back to stock</th></tr>
<?php foreach ($items as $i): $n = $i['qty'] - $i['returned_qty']; if (!$n) continue; ?><tr><td class="pic"><?= $pic($i) ?></td><td><?= e($i['description']) ?></td><td><?= e($i['batch_no']) ?></td><td class="r"><?= $n ?></td><td><input class="num" type="number" min="0" max="<?= $n ?>" value="0" name="qty[<?= (int)$i['id'] ?>]" aria-label="Quantity of <?= e($i['description']) ?> to return"></td><td><input type="checkbox" checked name="restock[<?= (int)$i['id'] ?>]" aria-label="Put <?= e($i['description']) ?> back in stock"></td></tr><?php endforeach ?></table>
<div class="grid"><?= select('Refund by', 'method', METHODS, val('SELECT method FROM sale_payments WHERE sale_id=? ORDER BY amount DESC LIMIT 1', [$id]) ?: 'cash') ?><?= field('Reason', 'reason', '', ['required' => true, 'maxlength' => 255]) ?></div>
<div class="row"><button class="btn danger">Refund these quantities</button><button class="btn danger" name="all" value="1">Refund everything left</button></div></form>
<?php endif; page_footer();
