<?php
require __DIR__ . '/includes/bootstrap.php';
// receipt.php?id=SALE prints the sale. receipt.php?refund=REFUND prints a refund slip.
$u = require_login();
// The till shows this page in a frame, so it alone allows same-origin framing.
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'self'");
$ref = get('refund') === '' ? null : row('SELECT r.*, u.full_name FROM sale_returns r JOIN users u ON u.id=r.user_id WHERE r.id=?', [(int)get('refund')]);
$s = get('refund') !== '' && !$ref ? null : row('SELECT s.*, u.full_name, c.name customer, c.phone customer_phone, a.full_name approver FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id LEFT JOIN users a ON a.id=s.rx_approved_by WHERE s.id=?', [$ref ? $ref['sale_id'] : (int)get('id')]);
if (!$s || ($u['role'] === 'cashier' && $s['user_id'] != $u['id'])) { http_response_code(404); exit('Receipt not found.'); }

if ($ref) {
    $items = rows('SELECT i.description, i.unit_price, SUM(ri.qty) qty, SUM(ri.amount) amount FROM sale_return_items ri JOIN sale_items i ON i.id=ri.sale_item_id WHERE ri.return_id=? GROUP BY i.medicine_id, i.description, i.unit_price ORDER BY MIN(ri.id)', [$ref['id']]);
} else { // batches are merged back into one printed line per medicine
    $items = rows('SELECT description, unit_price, SUM(qty) qty, SUM(qty)*unit_price amount FROM sale_items WHERE sale_id=? GROUP BY medicine_id, description, unit_price ORDER BY MIN(id)', [$s['id']]);
}
$pay = rows('SELECT method, amount FROM sale_payments WHERE sale_id=?', [$s['id']]);
$refunds = $ref ? [] : rows('SELECT refund_no, total FROM sale_returns WHERE sale_id=? ORDER BY id', [$s['id']]);
$refunded = array_sum(array_map(fn($r) => cents($r['total']), $refunds));
$no = $ref ? $ref['refund_no'] : $s['txn_no'];
$units = array_sum(array_column($items, 'qty'));
$line = fn($k, $v, $class = '') => '<tr class="' . $class . '"><td>' . e($k) . '</td><td class="r">' . $v . '</td></tr>';
page_head(($ref ? 'Refund ' : 'Receipt ') . $no, 'receipt'); ?>
<article class="slip">
  <header>
    <?php if (setting('logo') !== ''): ?><img class="logo" src="uploads/<?= e(setting('logo')) ?>" alt=""><?php endif ?>
    <h1><?= e(setting('store_name')) ?></h1>
    <p><?= nl2br(e(setting('store_address'))) ?><?= setting('store_phone') !== '' ? '<br>Tel ' . e(setting('store_phone')) : '' ?><?= setting('license_no') !== '' ? '<br>Pharmacy licence ' . e(setting('license_no')) : '' ?><?= setting('tax_id') !== '' ? '<br>Tax ID ' . e(setting('tax_id')) : '' ?></p>
  </header>
  <h2><?= $ref ? 'Refund receipt' : 'Sales receipt' ?></h2>
  <table class="meta">
    <?= $line($ref ? 'Refund ID' : 'Transaction ID', '<b>' . e($no) . '</b>') ?>
    <?= $ref ? $line('Original sale', e($s['txn_no'])) : '' ?>
    <?= $line('Date', e(date('d M Y, H:i:s', strtotime($ref ? $ref['created_at'] : $s['created_at'])))) ?>
    <?= $line($ref ? 'Refunded by' : 'Served by', e($ref ? $ref['full_name'] : $s['full_name'])) ?>
    <?= $line('Drawer session', (int)($ref ? $ref['shift_id'] : $s['shift_id'])) ?>
    <?= $line('Customer', e($s['customer'] ?: 'Walk-in')) ?>
  </table>
  <table class="items">
    <thead><tr><th>Item</th><th class="r">Qty</th><th class="r">Price</th><th class="r"><?= $ref ? 'Refund' : 'Amount' ?></th></tr></thead>
    <tbody>
    <?php foreach ($items as $i): ?>
      <tr class="name"><td colspan="4"><?= e($i['description']) ?></td></tr>
      <tr><td></td><td class="r"><?= (int)$i['qty'] ?></td><td class="r"><?= number_format((float)$i['unit_price'], 2) ?></td><td class="r"><?= number_format((float)$i['amount'], 2) ?></td></tr>
    <?php endforeach ?>
    </tbody>
  </table>
  <table class="tot">
  <?php if ($ref): ?>
    <?= $line('Items returned', $units) ?>
    <?= (float)$ref['tax'] > 0 ? $line('Tax included', money($ref['tax'])) : '' ?>
    <?= $line('Refunded', money($ref['total']), 'big') ?>
    <?= $line('Refund method', e(METHODS[$ref['method']])) ?>
    <?= $line('Reason', e($ref['reason'])) ?>
  <?php else: ?>
    <?= $line('Items', $units) ?>
    <?= $line('Subtotal', money($s['subtotal'])) ?>
    <?= (float)$s['discount'] > 0 ? $line('Discount', '-' . money($s['discount'])) : '' ?>
    <?= (float)$s['tax'] > 0 ? $line('Tax', money($s['tax'])) : '' ?>
    <?= $line('Total', money($s['total']), 'big') ?>
    <?php foreach ($pay as $p) echo $line('Paid by ' . lcfirst(METHODS[$p['method']]), money($p['method'] === 'cash' ? $p['amount'] + $s['change_due'] : $p['amount'])) ?>
    <?= (float)$s['change_due'] > 0 ? $line('Change', money($s['change_due'])) : '' ?>
    <?php foreach ($refunds as $r) echo $line($r['refund_no'], '-' . money($r['total'])) ?>
    <?= $refunds ? $line('Net paid after refunds', money(dec(cents($s['total']) - $refunded)), 'big') : '' ?>
  <?php endif ?>
  </table>
  <?php if ($refunds): ?><p class="stamp"><?= $refunded === cents($s['total']) ? 'Refunded in full' : 'Partly refunded' ?></p><?php endif ?>
  <?php if (!$ref && $s['rx_patient'] !== ''): ?><table class="meta"><?= $line('Patient', e($s['rx_patient'])) . $line('Prescriber', e($s['rx_prescriber'])) . ($s['rx_reference'] !== '' ? $line('Prescription no.', e($s['rx_reference'])) : '') . ($s['approver'] ? $line('Pharmacist', e($s['approver'])) : '') ?></table><?php endif ?>
  <footer>
    <?php if ($ref): ?><p class="sign">Customer signature</p>
    <?php else: ?><?= setting('return_policy') !== '' ? '<p>' . nl2br(e(setting('return_policy'))) . '</p>' : '' ?><p><?= nl2br(e(setting('receipt_footer'))) ?></p><?php endif ?>
    <?= barcode_svg($no) ?><p class="code"><?= e($no) ?></p>
  </footer>
  <button type="button" class="btn noprint" data-print>Print</button>
</article>
</body></html>
