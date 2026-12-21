<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$id = (int)get('id');

if ($id) { // an existing delivery
    if (is_post()) {
        try {
            tx(function () use ($id) {
                $p = row('SELECT * FROM purchases WHERE id=? FOR UPDATE', [$id]);
                $amt = cents(post('amount'));
                if (!$p || $amt <= 0 || $amt > cents($p['total']) - cents($p['amount_paid'])) throw new UserError('The payment must be more than 0 and no more than what is owed.');
                update('purchases', $id, ['amount_paid' => dec(cents($p['amount_paid']) + $amt)]);
                audit('supplier_payment', "PUR-$id " . dec($amt));
            });
            flash('Payment recorded.');
        } catch (UserError $ex) {
            flash($ex->getMessage(), 'err');
        }
        redirect("purchase.php?id=$id");
    }
    $p = row('SELECT p.*, s.name supplier, u.full_name FROM purchases p JOIN suppliers s ON s.id=p.supplier_id JOIN users u ON u.id=p.user_id WHERE p.id=?', [$id]);
    if (!$p) { flash('That purchase was not found.', 'err'); redirect('purchases.php'); }
    $owed = cents($p['total']) - cents($p['amount_paid']);
    page_header("Purchase PUR-$id"); ?>
<section class="panel"><p><?= e($p['supplier']) ?>, <?= e($p['purchase_date']) ?><?= $p['invoice_no'] !== '' ? ', invoice ' . e($p['invoice_no']) : '' ?>. Received by <?= e($p['full_name']) ?>. <?= e($p['notes']) ?></p>
<table><tr><th>Medicine</th><th>Batch</th><th>Expires</th><th class="r">Received</th><th class="r">Left</th><th class="r">Unit cost</th><th class="r">Cost</th></tr>
<?php foreach (rows('SELECT b.*, m.name, m.strength, m.form FROM batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.purchase_id=? ORDER BY b.id', [$id]) as $b): ?><tr><td><?= e(med_label($b)) ?></td><td><?= e($b['batch_no']) ?></td><td><?= e($b['expiry_date']) ?></td><td class="r"><?= (int)$b['qty_received'] ?></td><td class="r"><?= (int)$b['qty'] ?></td><td class="r"><?= money($b['unit_cost']) ?></td><td class="r"><?= money($b['qty_received'] * $b['unit_cost']) ?></td></tr><?php endforeach ?>
<tr><th colspan="6">Total</th><th class="r"><?= money($p['total']) ?></th></tr><tr><td colspan="6">Paid</td><td class="r"><?= money($p['amount_paid']) ?></td></tr></table></section>
<?php if ($owed > 0): ?><form method="post" class="panel narrow"><h2>Pay supplier</h2><?= csrf_field() ?><?= field('Amount', 'amount', dec($owed), ['inputmode' => 'decimal', 'required' => true]) ?><button class="btn main">Record payment</button></form><?php endif;
    page_footer();
    exit;
}

$error = '';
$lines = [];
if (is_post()) {
    foreach (is_array($_POST['line'] ?? null) ? $_POST['line'] : [] as $l) {
        $l = array_map(fn($k) => is_string($l[$k] ?? null) ? trim($l[$k]) : '', array_combine($k = ['medicine_id', 'batch_no', 'expiry_date', 'qty', 'unit_cost'], $k));
        if (implode('', $l) !== '') $lines[] = $l;
    }
    try {
        $id = receive_purchase(['supplier_id' => (int)post('supplier_id'), 'invoice_no' => post('invoice_no'), 'purchase_date' => post('purchase_date'), 'amount_paid' => post('amount_paid'), 'notes' => post('notes')], $lines, (int)$u['id']);
        flash('Stock received.');
        redirect("purchase.php?id=$id");
    } catch (UserError $ex) {
        $error = $ex->getMessage();
    }
}
$meds = [];
foreach (rows('SELECT id, name, strength, form, unit FROM medicines WHERE active=1 ORDER BY name, strength') as $m) $meds[$m['id']] = med_label($m) . ' (' . $m['unit'] . ')';
$suppliers = array_column(rows('SELECT id, name FROM suppliers WHERE active=1 ORDER BY name'), 'name', 'id');
$blank = ['medicine_id' => '', 'batch_no' => '', 'expiry_date' => '', 'qty' => '', 'unit_cost' => ''];
$line = function ($i, array $l) use ($meds) { ?>
<tr data-line><td><?= select('Medicine', "line[$i][medicine_id]", ['' => 'Choose'] + $meds, $l['medicine_id']) ?></td><td><?= field('Batch number', "line[$i][batch_no]", $l['batch_no'], ['maxlength' => 60]) ?></td><td><?= field('Expiry date', "line[$i][expiry_date]", $l['expiry_date'], ['type' => 'date']) ?></td><td><?= field('Quantity', "line[$i][qty]", $l['qty'], ['type' => 'number', 'min' => 1, 'data-qty' => true]) ?></td><td><?= field('Unit cost', "line[$i][unit_cost]", $l['unit_cost'], ['inputmode' => 'decimal', 'data-cost' => true]) ?></td><td><button type="button" class="link" data-remove>Remove</button></td></tr>
<?php };
page_header('Receive stock');
if ($error) echo '<div class="flash err" role="alert">' . e($error) . '</div>';
if (!$suppliers) echo '<div class="flash warn">Add a <a href="suppliers.php">supplier</a> first.</div>';
if (!$meds) echo '<div class="flash warn">Add a <a href="medicine.php">medicine</a> first.</div>'; ?>
<form method="post" class="panel" id="purchase"><?= csrf_field() ?>
<div class="grid"><?= select('Supplier', 'supplier_id', ['' => 'Choose'] + $suppliers, post('supplier_id'), true) ?><?= field('Supplier invoice number', 'invoice_no', post('invoice_no'), ['maxlength' => 60]) ?><?= field('Delivery date', 'purchase_date', post('purchase_date', date('Y-m-d')), ['type' => 'date', 'required' => true, 'max' => date('Y-m-d')]) ?></div>
<table class="entry"><tbody id="purchase-lines"><?php foreach ($lines ?: [$blank] as $i => $l) $line($i, $l) ?></tbody></table>
<template id="line-template"><?php $line('__I__', $blank) ?></template>
<div class="row"><button type="button" class="btn" id="add-line">Add another medicine</button><strong id="purchase-total" data-currency="<?= e(setting('currency')) ?>"></strong></div>
<div class="grid"><?= field('Paid now', 'amount_paid', post('amount_paid'), ['inputmode' => 'decimal', 'placeholder' => '0.00', 'hint' => 'The rest is tracked as owed']) ?><?= field('Notes', 'notes', post('notes'), ['maxlength' => 255]) ?></div>
<button class="btn main">Receive stock</button></form>
<?php page_footer('assets/js/purchase.js');
