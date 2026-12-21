<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
// The till shows this page in a frame, so it alone allows same-origin framing.
header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; frame-ancestors 'self'");
$s = row('SELECT s.*, u.full_name, c.name customer FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id WHERE s.id=?', [(int)get('id')]);
if (!$s || ($u['role'] === 'cashier' && $s['user_id'] != $u['id'])) { http_response_code(404); exit('Receipt not found.'); }
// Batches are merged back into one printed line per medicine.
$items = rows('SELECT description, SUM(qty) qty, unit_price FROM sale_items WHERE sale_id=? GROUP BY medicine_id, description, unit_price ORDER BY MIN(id)', [$s['id']]);
$pay = rows('SELECT method, amount FROM sale_payments WHERE sale_id=?', [$s['id']]);
$refunded = val('SELECT COALESCE(SUM(total),0) FROM sale_returns WHERE sale_id=?', [$s['id']]);
page_head('Receipt ' . sale_no($s['id']), 'receipt'); ?>
<div class="slip">
  <h1><?= e(setting('store_name')) ?></h1>
  <p class="c"><?= nl2br(e(setting('store_address'))) ?><?php if (setting('store_phone')): ?><br><?= e(setting('store_phone')) ?><?php endif; if (setting('license_no')): ?><br>Licence <?= e(setting('license_no')) ?><?php endif ?></p>
  <p><?= sale_no($s['id']) ?><br><?= e(date('j M Y, H:i', strtotime($s['created_at']))) ?><br>Served by <?= e($s['full_name']) ?><?php if ($s['customer']): ?><br>Customer: <?= e($s['customer']) ?><?php endif ?></p>
  <table>
  <?php foreach ($items as $i): ?>
    <tr><td><?= e($i['description']) ?><br><?= (int)$i['qty'] ?> × <?= money($i['unit_price']) ?></td><td class="r"><?= money($i['qty'] * $i['unit_price']) ?></td></tr>
  <?php endforeach ?>
  </table>
  <table class="tot">
    <tr><td>Subtotal</td><td class="r"><?= money($s['subtotal']) ?></td></tr>
    <?php if ((float)$s['discount'] > 0): ?><tr><td>Discount</td><td class="r">-<?= money($s['discount']) ?></td></tr><?php endif ?>
    <?php if ((float)$s['tax'] > 0): ?><tr><td>Tax</td><td class="r"><?= money($s['tax']) ?></td></tr><?php endif ?>
    <tr class="big"><td>Total</td><td class="r"><?= money($s['total']) ?></td></tr>
    <?php foreach ($pay as $p): $given = $p['method'] === 'cash' ? $p['amount'] + $s['change_due'] : $p['amount']; ?>
    <tr><td><?= e(METHODS[$p['method']]) ?></td><td class="r"><?= money($given) ?></td></tr>
    <?php endforeach; if ((float)$s['change_due'] > 0): ?><tr><td>Change</td><td class="r"><?= money($s['change_due']) ?></td></tr><?php endif ?>
    <?php if ((float)$refunded > 0): ?><tr><td>Refunded</td><td class="r">-<?= money($refunded) ?></td></tr><?php endif ?>
  </table>
  <p class="c"><?= nl2br(e(setting('receipt_footer'))) ?></p>
  <button type="button" class="btn noprint" data-print>Print</button>
</div>
</body></html>
