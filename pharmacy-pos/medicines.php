<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$edit = $u['role'] !== 'cashier';
if (is_post()) {
    if (!$edit) { http_response_code(403); exit('Not allowed.'); }
    try {
        insert('categories', ['name' => required(post('category'), 'Category', 100)]);
        flash('Category added.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    } catch (PDOException $ex) {
        if (!is_duplicate($ex)) throw $ex;
        flash('That category already exists.', 'err');
    }
    redirect('medicines.php');
}
$q = get('q'); $cat = get('cat'); $show = get('show');
$where = $show === 'inactive' ? 'active=0' : 'active=1';
$args = [];
if ($q !== '') {
    $like = '%' . addcslashes($q, '%_\\') . '%';
    $where .= ' AND (name LIKE ? OR generic_name LIKE ? OR barcode=?)';
    array_push($args, $like, $like, $q);
}
if (ctype_digit($cat)) { $where .= ' AND category_id=?'; $args[] = $cat; }
if ($show === 'low') $where .= ' AND on_hand<=reorder_level';
$from = '(SELECT m.*, c.name category, ' . ON_HAND . " on_hand FROM medicines m LEFT JOIN categories c ON c.id=m.category_id) x WHERE $where";
if (get('export') === 'csv' && $edit) {
    send_csv('medicines.csv', ['Barcode', 'Name', 'Generic', 'Strength', 'Form', 'Unit', 'Category', 'Price', 'Tax %', 'In stock', 'Reorder at', 'Shelf', 'Prescription'],
        rows("SELECT barcode,name,generic_name,strength,form,unit,category,sell_price,tax_rate,on_hand,reorder_level,shelf,IF(rx_required,'Yes','No') FROM $from ORDER BY name", $args));
}
$per = 50; $page = page_no();
$total = (int)val("SELECT COUNT(*) FROM $from", $args);
$list = rows("SELECT * FROM $from ORDER BY name, strength LIMIT $per OFFSET " . ($page - 1) * $per, $args);
$cats = array_column(rows('SELECT id, name FROM categories ORDER BY name'), 'name', 'id');
page_header('Medicines', $edit ? '<a class="btn" href="?' . e(http_build_query(['export' => 'csv'] + $_GET)) . '">Export CSV</a><a class="btn main" href="medicine.php">Add medicine</a>' : ''); ?>
<form class="filters">
  <?= field('Name, generic or barcode', 'q', $q, ['type' => 'search']) ?>
  <?= select('Category', 'cat', ['' => 'All'] + $cats, $cat) ?>
  <?= select('Show', 'show', ['' => 'On sale', 'low' => 'Low stock', 'inactive' => 'Discontinued'], $show) ?>
  <button class="btn">Show</button>
</form>
<section class="panel">
<?php if (!$list): ?><p class="empty">No medicines match.</p><?php else: ?>
<table><tr><th></th><th>Medicine</th><th>Generic</th><th>Category</th><th>Shelf</th><th>Sold as</th><th class="r">Price</th><th class="r">In stock</th></tr>
<?php foreach ($list as $m): ?><tr><td class="pic"><?= med_thumb($m) ?></td>
<td><?= $edit ? '<a href="medicine.php?id=' . (int)$m['id'] . '">' . e(med_label($m)) . '</a>' : e(med_label($m)) ?><?= $m['rx_required'] ? ' <span class="tag rx">Rx</span>' : '' ?></td>
<td><?= e($m['generic_name']) ?></td><td><?= e($m['category']) ?></td><td><?= e($m['shelf']) ?></td><td><?= e($m['unit']) ?></td><td class="r"><?= money($m['sell_price']) ?></td>
<td class="r"><?= (int)$m['on_hand'] ?><?= $m['on_hand'] == 0 ? ' <span class="tag bad">Out</span>' : ($m['on_hand'] <= $m['reorder_level'] ? ' <span class="tag warn">Low</span>' : '') ?></td></tr><?php endforeach ?></table>
<?php pager($page, $total, $per); endif ?></section>
<?php if ($edit): ?><form method="post" class="filters"><?= csrf_field() ?><?= field('New category', 'category', '', ['maxlength' => 100, 'required' => true]) ?><button class="btn">Add category</button></form><?php endif;
page_footer();
