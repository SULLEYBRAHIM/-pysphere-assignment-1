<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$from = date_or(get('from'), date('Y-m-d', strtotime('-6 days')));
$to = date_or(get('to'), date('Y-m-d'));
$q = get('q');
$where = 's.created_at>=? AND s.created_at<? + INTERVAL 1 DAY';
$args = [$from, $to];
if (preg_match('/^s?-?0*(\d{1,9})$/i', $q, $m)) { // a receipt number ignores the dates
    $where = 's.id=?';
    $args = [$m[1]];
} elseif ($q !== '') {
    $where .= ' AND (c.name LIKE ? OR s.rx_patient LIKE ? OR s.rx_reference LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($args, $like, $like, $like);
}
if ($u['role'] === 'cashier') { $where .= ' AND s.user_id=?'; $args[] = $u['id']; }
$per = 40; $page = page_no();
$sum = row("SELECT COUNT(*) n, COALESCE(SUM(s.total),0) t FROM sales s LEFT JOIN customers c ON c.id=s.customer_id WHERE $where", $args);
$list = rows("SELECT s.*, u.full_name, c.name customer, (SELECT SUM(total) FROM sale_returns r WHERE r.sale_id=s.id) refunded,
    (SELECT GROUP_CONCAT(p.method) FROM sale_payments p WHERE p.sale_id=s.id) methods
    FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id WHERE $where ORDER BY s.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args);
page_header('Sales'); ?>
<form class="filters">
  <?= field('From', 'from', $from, ['type' => 'date']) ?><?= field('To', 'to', $to, ['type' => 'date']) ?>
  <?= field('Receipt number, customer or patient', 'q', $q, ['type' => 'search']) ?><button class="btn">Show</button>
</form>
<section class="panel"><p><?= (int)$sum['n'] ?> receipts, <?= money($sum['t']) ?> before refunds</p>
<?php if (!$list): ?><p class="empty">No sales match. Widen the dates or clear the search.</p><?php else: ?>
<table><tr><th>Receipt</th><th>Time</th><th>Customer</th><th>Sold by</th><th>Paid by</th><th class="r">Total</th><th class="r">Refunded</th></tr>
<?php foreach ($list as $s): ?>
<tr><td><a href="sale.php?id=<?= (int)$s['id'] ?>"><?= sale_no($s['id']) ?></a><?= $s['rx_patient'] !== '' ? ' <span class="tag rx">Rx</span>' : '' ?></td><td><?= e(substr($s['created_at'], 0, 16)) ?></td><td><?= e($s['customer'] ?: 'Walk-in') ?></td><td><?= e($s['full_name']) ?></td>
<td><?= e(implode(', ', array_map(fn($k) => METHODS[$k] ?? '', array_filter(explode(',', (string)$s['methods']))))) ?></td><td class="r"><?= money($s['total']) ?></td><td class="r"><?= $s['refunded'] ? money($s['refunded']) : '' ?></td></tr>
<?php endforeach ?></table><?php pager($page, (int)$sum['n'], $per); endif ?></section>
<?php page_footer();
