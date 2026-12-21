<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$id = (int)get('id');
$canRefund = $u['role'] !== 'cashier';
if (is_post()) {
    if (!$canRefund) { http_response_code(403); exit('Only a pharmacist or administrator can refund.'); }
    try {
        return_sale($id, is_array($_POST['qty'] ?? null) ? $_POST['qty'] : [], is_array($_POST['restock'] ?? null) ? array_keys($_POST['restock']) : [], post('method'), post('reason'), $u);
        flash('Refund recorded.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect("sale.php?id=$id");
}
$s = row('SELECT s.*, u.full_name, c.name customer, a.full_name approver FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN users a ON a.id=s.rx_approved_by WHERE s.id=?', [$id]);
if (!$s || (!$canRefund && $s['user_id'] != $u['id'])) { flash('That sale was not found.', 'err'); redirect('sales.php'); }
$items = rows('SELECT i.*, b.batch_no, b.expiry_date FROM sale_items i JOIN batches b ON b.id=i.batch_id WHERE i.sale_id=? ORDER BY i.id', [$id]);
$returns = rows('SELECT r.*, u.full_name FROM sale_returns r JOIN users u ON u.id=r.user_id WHERE r.sale_id=? ORDER BY r.id', [$id]);
$left = array_sum(array_map(fn($i) => $i['qty'] - $i['returned_qty'], $items));
page_header('Receipt ' . sale_no($id), '<a class="btn" href="receipt.php?id=' . $id . '" target="_blank" rel="noopener">Print receipt</a>'); ?>
<section class="panel"><p><?= e(date('j M Y, H:i', strtotime($s['created_at']))) ?>, sold by <?= e($s['full_name']) ?> to <?= e($s['customer'] ?: 'a walk-in customer') ?>.</p>
<?php if ($s['rx_patient'] !== ''): ?><p><span class="tag rx">Rx</span> Patient <?= e($s['rx_patient']) ?>, prescribed by <?= e($s['rx_prescriber']) ?><?= $s['rx_reference'] !== '' ? ', number ' . e($s['rx_reference']) : '' ?><?= $s['approver'] ? '. Approved by ' . e($s['approver']) : '' ?>.</p><?php endif ?>
<table><tr><th>Item</th><th>Batch</th><th class="r">Qty</th><th class="r">Price</th><th class="r">Discount</th><th class="r">Tax</th><th class="r">Paid</th><th class="r">Returned</th></tr>
<?php foreach ($items as $i): ?><tr><td><?= e($i['description']) ?></td><td><?= e($i['batch_no']) ?></td><td class="r"><?= (int)$i['qty'] ?></td><td class="r"><?= money($i['unit_price']) ?></td><td class="r"><?= money($i['discount']) ?></td><td class="r"><?= money($i['tax']) ?></td><td class="r"><?= money($i['line_total']) ?></td><td class="r"><?= (int)$i['returned_qty'] ?: '' ?></td></tr><?php endforeach ?>
<tr><th colspan="6">Total</th><th class="r"><?= money($s['total']) ?></th><th></th></tr></table></section>
<?php if ($returns): ?><section class="panel"><h2>Refunds</h2><table><tr><th>Time</th><th>By</th><th>Reason</th><th>Method</th><th class="r">Amount</th></tr>
<?php foreach ($returns as $r): ?><tr><td><?= e(substr($r['created_at'], 0, 16)) ?></td><td><?= e($r['full_name']) ?></td><td><?= e($r['reason']) ?></td><td><?= e(METHODS[$r['method']]) ?></td><td class="r"><?= money($r['total']) ?></td></tr><?php endforeach ?></table></section><?php endif ?>
<?php if ($canRefund && $left): ?>
<form method="post" class="panel" data-confirm="Record this refund? It cannot be undone."><h2>Refund items</h2><?= csrf_field() ?>
<p>Tick "Back to shelf" only for sealed, undamaged items you may legally resell.</p>
<table><tr><th>Item</th><th>Batch</th><th class="r">Can return</th><th>Return</th><th>Back to shelf</th></tr>
<?php foreach ($items as $i): $n = $i['qty'] - $i['returned_qty']; if (!$n) continue; ?><tr><td><?= e($i['description']) ?></td><td><?= e($i['batch_no']) ?></td><td class="r"><?= $n ?></td><td><input class="num" type="number" min="0" max="<?= $n ?>" value="0" name="qty[<?= (int)$i['id'] ?>]" aria-label="Quantity of <?= e($i['description']) ?> to return"></td><td><input type="checkbox" name="restock[<?= (int)$i['id'] ?>]" aria-label="Put <?= e($i['description']) ?> back on the shelf"></td></tr><?php endforeach ?></table>
<div class="grid"><?= select('Refund by', 'method', METHODS) ?><?= field('Reason', 'reason', '', ['required' => true, 'maxlength' => 255]) ?></div>
<button class="btn danger">Refund</button></form>
<?php endif; page_footer();
