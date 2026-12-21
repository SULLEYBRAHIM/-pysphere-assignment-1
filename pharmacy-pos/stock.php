<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$view = in_array(get('view'), ['all', 'expired', 'soon'], true) ? get('view') : 'all';
if (is_post()) {
    try {
        $off = post('action') === 'writeoff';
        adjust_batch((int)post('batch_id'), $off ? 0 : whole(post('counted'), 'Counted quantity'), post('reason'), $off ? 'writeoff' : 'adjustment', (int)$u['id']);
        flash($off ? 'Batch written off.' : 'Stock corrected.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect('stock.php?' . http_build_query(['view' => $view, 'q' => get('q')]));
}
$warn = (int)setting('expiry_warning_days');
$q = get('q');
// A search also finds emptied batches, so a miscount to zero can be corrected.
$where = $q === '' ? 'b.qty>0' : '1=1';
$args = [];
if ($view === 'expired') $where .= ' AND b.qty>0 AND b.expiry_date<=CURDATE()';
if ($view === 'soon') $where .= " AND b.qty>0 AND b.expiry_date>CURDATE() AND b.expiry_date<=CURDATE()+INTERVAL $warn DAY";
if ($q !== '') { $like = '%' . addcslashes($q, '%_\\') . '%'; $where .= ' AND (m.name LIKE ? OR m.generic_name LIKE ? OR b.batch_no LIKE ?)'; array_push($args, $like, $like, $like); }
$per = 50; $page = page_no();
$sum = row("SELECT COUNT(*) n, COALESCE(SUM(b.qty*b.unit_cost),0) cost FROM batches b JOIN medicines m ON m.id=b.medicine_id WHERE $where", $args);
$list = rows("SELECT b.*, m.name, m.strength, m.form FROM batches b JOIN medicines m ON m.id=b.medicine_id WHERE $where ORDER BY b.expiry_date, m.name, b.id LIMIT $per OFFSET " . ($page - 1) * $per, $args);
page_header('Stock and expiry', '<a class="btn main" href="purchase.php">Receive stock</a>'); ?>
<form class="filters"><?= field('Medicine or batch number', 'q', $q, ['type' => 'search']) ?>
<?= select('Show', 'view', ['all' => 'All batches', 'soon' => "Expiring within $warn days", 'expired' => 'Expired'], $view) ?><button class="btn">Show</button></form>
<section class="panel"><p><?= (int)$sum['n'] ?> batches, <?= money($sum['cost']) ?> at cost. Expired batches can't be sold at the till.</p>
<?php if (!$list): ?><p class="empty">No batches match.</p><?php else: ?>
<table><tr><th>Medicine</th><th>Batch</th><th>Expires</th><th></th><th class="r">Qty</th><th class="r">Value</th><th></th></tr>
<?php foreach ($list as $b): ?><tr><td><a href="medicine.php?id=<?= (int)$b['medicine_id'] ?>"><?= e(med_label($b)) ?></a></td><td><?= e($b['batch_no']) ?></td><td><?= e($b['expiry_date']) ?></td><td><?= expiry_tag($b['expiry_date']) ?></td><td class="r"><?= (int)$b['qty'] ?></td><td class="r"><?= money($b['qty'] * $b['unit_cost']) ?></td>
<td class="r"><details class="inline"><summary>Correct</summary>
<form method="post"><?= csrf_field() ?><input type="hidden" name="batch_id" value="<?= (int)$b['id'] ?>">
<?= field('Counted quantity', 'counted', $b['qty'], ['type' => 'number', 'min' => 0]) ?>
<?= field('Reason', 'reason', '', ['required' => true, 'maxlength' => 255, 'placeholder' => 'Breakage, recount, expired']) ?>
<div class="row"><button class="btn" name="action" value="adjust">Set quantity</button><?php if ($b['qty'] > 0): ?><button class="btn danger" name="action" value="writeoff">Write off all</button><?php endif ?></div></form></details></td></tr><?php endforeach ?></table>
<?php pager($page, (int)$sum['n'], $per); endif ?></section>
<?php page_footer();
