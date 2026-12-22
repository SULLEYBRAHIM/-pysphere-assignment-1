<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$from = date_or(get('from'), date('Y-m-d', strtotime('-6 days')));
$to = date_or(get('to'), date('Y-m-d'));
$q = get('q');
$where = 's.created_at>=? AND s.created_at<? + INTERVAL 1 DAY';
$args = [$from, $to];
$id = strtoupper(str_replace(' ', '', $q));
if (preg_match('/^(TXN|RFD)-/', $id)) { // a typed or scanned ID ignores the dates
    if (preg_match('/-\d{2}$/', $id) && strlen($id) >= 22 && !txn_valid($id)) flash('That ID has a typing mistake: its check digits do not match.', 'err');
    $where = $id[0] === 'T' ? 's.txn_no LIKE ?' : 's.id IN (SELECT sale_id FROM sale_returns WHERE refund_no LIKE ?)';
    $args = [addcslashes($id, '%_\\') . '%'];
} elseif (ctype_digit($q)) { // the running number on its own
    $where = 's.id=?';
    $args = [$q];
} elseif ($q !== '') {
    $where .= ' AND (c.name LIKE ? OR s.rx_patient LIKE ? OR s.rx_reference LIKE ?)';
    $like = '%' . addcslashes($q, '%_\\') . '%';
    array_push($args, $like, $like, $like);
}
if ($u['role'] === 'cashier') { $where .= ' AND s.user_id=?'; $args[] = $u['id']; }
$per = 40; $page = page_no();
$sum = row("SELECT COUNT(*) n, COALESCE(SUM(s.total),0) t, COALESCE(SUM((SELECT SUM(r.total) FROM sale_returns r WHERE r.sale_id=s.id)),0) back FROM sales s LEFT JOIN customers c ON c.id=s.customer_id WHERE $where", $args);
$list = rows("SELECT s.*, u.full_name, c.name customer, (SELECT SUM(total) FROM sale_returns r WHERE r.sale_id=s.id) refunded,
    (SELECT GROUP_CONCAT(p.method) FROM sale_payments p WHERE p.sale_id=s.id) methods
    FROM sales s JOIN users u ON u.id=s.user_id LEFT JOIN customers c ON c.id=s.customer_id WHERE $where ORDER BY s.id DESC LIMIT $per OFFSET " . ($page - 1) * $per, $args);
page_header('Sales'); ?>
<form class="filters">
  <?= field('From', 'from', $from, ['type' => 'date']) ?><?= field('To', 'to', $to, ['type' => 'date']) ?>
  <?= field('Transaction ID, customer or patient', 'q', $q, ['type' => 'search']) ?><button class="btn">Show</button>
</form>
<section class="panel"><p><?= (int)$sum['n'] ?> <?= $sum['n'] == 1 ? 'sale' : 'sales' ?>, <?= money($sum['t']) ?> sold, <?= money($sum['back']) ?> refunded, <strong><?= money($sum['t'] - $sum['back']) ?> kept</strong></p>
<?php if (!$list): ?><p class="empty">No sales match. Widen the dates or clear the search.</p><?php else: ?>
<table><tr><th>Transaction ID</th><th>Time</th><th>Customer</th><th>Sold by</th><th>Paid by</th><th class="r">Total</th><th class="r">Refunded</th><th class="r">Kept</th></tr>
<?php foreach ($list as $s): ?>
<tr><td><a href="sale.php?id=<?= (int)$s['id'] ?>"><?= e($s['txn_no']) ?></a><?= $s['rx_patient'] !== '' ? ' <span class="tag rx">Rx</span>' : '' ?></td><td><?= e(substr($s['created_at'], 0, 16)) ?></td><td><?= e($s['customer'] ?: 'Walk-in') ?></td><td><?= e($s['full_name']) ?></td>
<td><?= e(implode(', ', array_map(fn($k) => METHODS[$k] ?? '', array_filter(explode(',', (string)$s['methods']))))) ?></td><td class="r"><?= money($s['total']) ?></td><td class="r"><?= $s['refunded'] ? '-' . money($s['refunded']) . ' <span class="tag bad">' . ($s['refunded'] === $s['total'] ? 'Refunded' : 'Part') . '</span>' : '' ?></td><td class="r"><?= money($s['total'] - $s['refunded']) ?></td></tr>
<?php endforeach ?></table><?php pager($page, (int)$sum['n'], $per); endif ?></section>
<?php page_footer();
