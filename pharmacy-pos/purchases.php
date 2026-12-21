<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$sup = get('supplier'); $due = get('show') === 'due';
$where = '1=1'; $args = [];
if (ctype_digit($sup)) { $where .= ' AND p.supplier_id=?'; $args[] = $sup; }
if ($due) $where .= ' AND p.amount_paid<p.total';
$per = 40; $page = page_no();
$sum = row("SELECT COUNT(*) n, COALESCE(SUM(p.total-p.amount_paid),0) owed FROM purchases p WHERE $where", $args);
$list = rows("SELECT p.*, s.name supplier FROM purchases p JOIN suppliers s ON s.id=p.supplier_id WHERE $where ORDER BY p.purchase_date DESC, p.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args);
page_header('Purchases', '<a class="btn main" href="purchase.php">Receive stock</a>'); ?>
<form class="filters"><?= select('Supplier', 'supplier', ['' => 'All'] + array_column(rows('SELECT id, name FROM suppliers ORDER BY name'), 'name', 'id'), $sup) ?>
<?= select('Show', 'show', ['' => 'All', 'due' => 'Still owed'], get('show')) ?><button class="btn">Show</button></form>
<section class="panel"><p><?= (int)$sum['n'] ?> deliveries, <?= money($sum['owed']) ?> owed to suppliers</p>
<?php if (!$list): ?><p class="empty">No purchases yet. Receive stock to add the first.</p><?php else: ?>
<table><tr><th>Number</th><th>Date</th><th>Supplier</th><th>Invoice</th><th class="r">Total</th><th class="r">Owed</th></tr>
<?php foreach ($list as $p): $o = cents($p['total']) - cents($p['amount_paid']); ?><tr><td><a href="purchase.php?id=<?= (int)$p['id'] ?>">PUR-<?= (int)$p['id'] ?></a></td><td><?= e($p['purchase_date']) ?></td><td><?= e($p['supplier']) ?></td><td><?= e($p['invoice_no']) ?></td><td class="r"><?= money($p['total']) ?></td><td class="r"><?= $o ? money(dec($o)) : '<span class="tag good">Paid</span>' ?></td></tr><?php endforeach ?></table>
<?php pager($page, (int)$sum['n'], $per); endif ?></section>
<?php page_footer();
