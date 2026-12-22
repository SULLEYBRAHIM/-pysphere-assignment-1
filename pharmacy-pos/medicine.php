<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$id = (int)get('id');
$m = $id ? row('SELECT * FROM medicines WHERE id=?', [$id]) : null;
if ($id && !$m) { flash('That medicine was not found.', 'err'); redirect('medicines.php'); }
$error = '';
$f = $m ?? ['barcode' => '', 'name' => '', 'generic_name' => '', 'strength' => '', 'form' => '', 'unit' => 'pack', 'category_id' => '', 'sell_price' => '', 'tax_rate' => '0', 'reorder_level' => 10, 'shelf' => '', 'rx_required' => 0, 'active' => 1];
if (is_post()) {
    foreach ($f as $k => $_) if (!in_array($k, ['id', 'created_at', 'image'], true)) $f[$k] = post($k);
    try {
        $price = cents($f['sell_price']);
        if ($f['sell_price'] === '' || $price < 0 || $price > 100000000) throw new UserError('Selling price must be between 0 and 1,000,000.');
        $tax = cents($f['tax_rate']);
        if ($tax < 0 || $tax > 10000) throw new UserError('Tax must be between 0 and 100%.');
        $data = [
            'barcode' => limited($f['barcode'], 'Barcode', 64) ?: null,
            'name' => required($f['name'], 'Name'),
            'generic_name' => limited($f['generic_name'], 'Generic name', 150),
            'strength' => limited($f['strength'], 'Strength', 50),
            'form' => limited($f['form'], 'Form', 50),
            'unit' => required($f['unit'], 'Sold as', 30),
            'category_id' => (int)$f['category_id'] ?: null,
            'sell_price' => dec($price), 'tax_rate' => dec($tax),
            'reorder_level' => whole($f['reorder_level'], 'Reorder level'),
            'shelf' => limited($f['shelf'], 'Shelf', 50),
            'rx_required' => (int)($f['rx_required'] === '1'), 'active' => (int)($f['active'] === '1'),
        ];
        $old = $m['image'] ?? '';
        $new = save_upload('photo', 'med');
        if ($new !== null) $data['image'] = $new;
        elseif (post('remove_photo') === '1') $data['image'] = '';
        if ($id) {
            update('medicines', $id, $data);
            if ($m['sell_price'] !== $data['sell_price']) audit('price_change', med_label($m) . ": {$m['sell_price']} to {$data['sell_price']}");
        } else {
            $id = insert('medicines', $data);
            audit('medicine_added', med_label($data));
        }
        if ($old !== '' && isset($data['image'])) delete_upload($old);
        flash($m ? 'Saved.' : 'Medicine added. Record a purchase to put stock on the shelf.');
        redirect("medicine.php?id=$id");
    } catch (UserError $ex) {
        $error = $ex->getMessage();
    } catch (PDOException $ex) {
        if (!empty($new)) delete_upload($new); // saved to disk, but the row was refused
        if (!is_duplicate($ex)) throw $ex;
        $error = 'Another medicine already has that barcode.';
    }
}
$cats = array_column(rows('SELECT id, name FROM categories ORDER BY name'), 'name', 'id');
page_header($m ? med_label($m) : 'Add medicine');
if ($error) echo '<div class="flash err" role="alert">' . e($error) . '</div>'; ?>
<form method="post" class="panel" enctype="multipart/form-data"><?= csrf_field() ?>
<div class="photo"><img id="photo-preview" src="<?= e($m ? med_image($m) : 'assets/icon.svg') ?>" alt="Picture shown at the till" width="120" height="120">
<div><label class="field"><span>Photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-preview="photo-preview"><small>JPG, PNG or WebP. Without one, the till shows a drawn pack with the medicine's name.</small></label>
<?= $m && $m['image'] !== '' ? check('Remove this photo', 'remove_photo', false) : '' ?></div></div>
<div class="grid">
<?= field('Name', 'name', $f['name'], ['required' => true, 'maxlength' => 150]) ?>
<?= field('Generic name', 'generic_name', $f['generic_name'], ['maxlength' => 150]) ?>
<?= field('Strength', 'strength', $f['strength'], ['maxlength' => 50, 'placeholder' => '500 mg']) ?>
<?= field('Form', 'form', $f['form'], ['maxlength' => 50, 'placeholder' => 'Tablet']) ?>
<?= field('Sold as', 'unit', $f['unit'], ['required' => true, 'maxlength' => 30, 'hint' => 'One of these is 1 unit of stock, e.g. strip of 10']) ?>
<?= select('Category', 'category_id', ['' => 'None'] + $cats, $f['category_id']) ?>
<?= field('Barcode', 'barcode', $f['barcode'], ['maxlength' => 64]) ?>
<?= field('Shelf', 'shelf', $f['shelf'], ['maxlength' => 50]) ?>
<?= field('Selling price', 'sell_price', $f['sell_price'], ['required' => true, 'inputmode' => 'decimal', 'hint' => 'Before tax, per unit']) ?>
<?= field('Tax %', 'tax_rate', $f['tax_rate'], ['required' => true, 'inputmode' => 'decimal']) ?>
<?= field('Reorder level', 'reorder_level', $f['reorder_level'], ['type' => 'number', 'min' => 0, 'required' => true]) ?>
</div>
<?= check('Needs a prescription', 'rx_required', (bool)$f['rx_required']) ?>
<?= check('On sale', 'active', (bool)$f['active']) ?>
<button class="btn main">Save</button></form>
<?php if ($m):
$batches = rows('SELECT b.*, s.name supplier FROM batches b LEFT JOIN purchases p ON p.id=b.purchase_id LEFT JOIN suppliers s ON s.id=p.supplier_id WHERE b.medicine_id=? AND b.qty>0 ORDER BY b.expiry_date', [$id]);
$moves = rows('SELECT v.*, b.batch_no, u.full_name FROM stock_movements v JOIN batches b ON b.id=v.batch_id JOIN users u ON u.id=v.user_id WHERE v.medicine_id=? ORDER BY v.id DESC LIMIT 50', [$id]); ?>
<section class="panel"><h2>Batches in stock</h2><?php if (!$batches): ?><p class="empty">No stock. <a href="purchase.php">Record a purchase</a>.</p><?php else: ?>
<table><tr><th>Batch</th><th>Expires</th><th></th><th>Supplier</th><th class="r">Cost</th><th class="r">Qty</th></tr>
<?php foreach ($batches as $b): ?><tr><td><?= e($b['batch_no']) ?></td><td><?= e($b['expiry_date']) ?></td><td><?= expiry_tag($b['expiry_date']) ?></td><td><?= e($b['supplier']) ?></td><td class="r"><?= money($b['unit_cost']) ?></td><td class="r"><?= (int)$b['qty'] ?></td></tr><?php endforeach ?></table><?php endif ?></section>
<section class="panel"><h2>Last 50 stock movements</h2><table><tr><th>Time</th><th>Type</th><th>Batch</th><th class="r">Change</th><th>Reference</th><th>Note</th><th>By</th></tr>
<?php foreach ($moves as $v): ?><tr><td><?= e(substr($v['created_at'], 0, 16)) ?></td><td><?= e(ucfirst($v['type'] === 'writeoff' ? 'write-off' : $v['type'])) ?></td><td><?= e($v['batch_no']) ?></td><td class="r"><?= $v['qty_change'] > 0 ? '+' : '' ?><?= (int)$v['qty_change'] ?></td><td><?= e($v['reference']) ?></td><td><?= e($v['note']) ?></td><td><?= e($v['full_name']) ?></td></tr><?php endforeach ?></table></section>
<?php endif; page_footer();
