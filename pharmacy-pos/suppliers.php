<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin', 'pharmacist');
$id = (int)get('id');
if (is_post()) {
    try {
        $d = ['name' => required(post('name'), 'Name'), 'contact_person' => limited(post('contact_person'), 'Contact', 100), 'phone' => limited(post('phone'), 'Phone', 40),
            'email' => limited(post('email'), 'Email', 150), 'address' => limited(post('address'), 'Address', 255), 'active' => (int)(!$id || post('active') === '1')];
        $id ? update('suppliers', $id, $d) : insert('suppliers', $d);
        flash('Supplier saved.');
        redirect('suppliers.php');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
        redirect('suppliers.php' . ($id ? "?id=$id" : ''));
    }
}
$f = ($id ? row('SELECT * FROM suppliers WHERE id=?', [$id]) : null) ?? ['name' => '', 'contact_person' => '', 'phone' => '', 'email' => '', 'address' => '', 'active' => 1];
page_header('Suppliers'); ?>
<div class="side-form"><section class="panel"><table><tr><th>Name</th><th>Contact</th><th>Phone</th><th class="r">Owed</th></tr>
<?php foreach (rows('SELECT s.*, (SELECT COALESCE(SUM(total-amount_paid),0) FROM purchases p WHERE p.supplier_id=s.id) owed FROM suppliers s ORDER BY s.active DESC, s.name') as $s): ?><tr><td><a href="?id=<?= (int)$s['id'] ?>"><?= e($s['name']) ?></a><?= $s['active'] ? '' : ' <span class="tag">Inactive</span>' ?></td><td><?= e($s['contact_person']) ?></td><td><?= e($s['phone']) ?></td><td class="r"><a href="purchases.php?show=due&amp;supplier=<?= (int)$s['id'] ?>"><?= money($s['owed']) ?></a></td></tr><?php endforeach ?></table></section>
<form method="post" class="panel"><h2><?= $id ? 'Edit supplier' : 'Add supplier' ?></h2><?= csrf_field() ?>
<?= field('Name', 'name', $f['name'], ['required' => true, 'maxlength' => 150]) ?><?= field('Contact person', 'contact_person', $f['contact_person'], ['maxlength' => 100]) ?><?= field('Phone', 'phone', $f['phone'], ['maxlength' => 40]) ?><?= field('Email', 'email', $f['email'], ['type' => 'email', 'maxlength' => 150]) ?><?= field('Address', 'address', $f['address'], ['maxlength' => 255]) ?>
<?= $id ? check('Active', 'active', (bool)$f['active']) : '' ?><button class="btn main">Save</button><?= $id ? ' <a class="btn" href="suppliers.php">Cancel</a>' : '' ?></form></div>
<?php page_footer();
