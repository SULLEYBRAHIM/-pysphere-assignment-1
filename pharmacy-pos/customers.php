<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$id = (int)get('id');
if (is_post()) {
    try {
        $dob = post('date_of_birth');
        if ($dob !== '' && (!valid_date($dob) || $dob > date('Y-m-d'))) throw new UserError('Check the date of birth.');
        $d = ['name' => required(post('name'), 'Name'), 'phone' => limited(post('phone'), 'Phone', 40), 'email' => limited(post('email'), 'Email', 150),
            'date_of_birth' => $dob ?: null, 'allergies' => limited(post('allergies'), 'Allergies', 255), 'notes' => limited(post('notes'), 'Notes', 2000), 'active' => (int)(!$id || post('active') === '1')];
        $id ? update('customers', $id, $d) : insert('customers', $d);
        flash('Customer saved.');
        redirect('customers.php');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
        redirect('customers.php' . ($id ? "?id=$id" : ''));
    }
}
$f = ($id ? row('SELECT * FROM customers WHERE id=?', [$id]) : null) ?? ['name' => '', 'phone' => '', 'email' => '', 'date_of_birth' => '', 'allergies' => '', 'notes' => '', 'active' => 1];
$q = get('q'); $like = '%' . addcslashes($q, '%_\\') . '%';
$per = 40; $page = page_no();
$total = (int)val('SELECT COUNT(*) FROM customers WHERE name LIKE ? OR phone LIKE ?', [$like, $like]);
$list = rows("SELECT c.*, (SELECT COUNT(*) FROM sales s WHERE s.customer_id=c.id) visits FROM customers c WHERE c.name LIKE ? OR c.phone LIKE ? ORDER BY c.active DESC, c.name LIMIT $per OFFSET " . ($page - 1) * $per, [$like, $like]);
page_header('Customers'); ?>
<form class="filters"><?= field('Name or phone', 'q', $q, ['type' => 'search']) ?><button class="btn">Show</button></form>
<div class="side-form"><div><section class="panel"><?php if (!$list): ?><p class="empty">No customers match.</p><?php else: ?><table><tr><th>Name</th><th>Phone</th><th>Allergies</th><th class="r">Purchases</th></tr>
<?php foreach ($list as $c): ?><tr><td><a href="?id=<?= (int)$c['id'] ?>"><?= e($c['name']) ?></a><?= $c['active'] ? '' : ' <span class="tag">Inactive</span>' ?></td><td><?= e($c['phone']) ?></td><td><?= $c['allergies'] !== '' ? '<span class="tag bad">' . e($c['allergies']) . '</span>' : '' ?></td><td class="r"><?= (int)$c['visits'] ?></td></tr><?php endforeach ?></table><?php pager($page, $total, $per); endif ?></section>
<?php if ($id && $u['role'] !== 'cashier'): ?><section class="panel"><h2>What <?= e($f['name']) ?> bought</h2><table><tr><th>Date</th><th>Receipt</th><th>Item</th><th class="r">Qty</th></tr>
<?php foreach (rows('SELECT s.id, s.txn_no, s.created_at, i.description, SUM(i.qty-i.returned_qty) qty FROM sales s JOIN sale_items i ON i.sale_id=s.id WHERE s.customer_id=? GROUP BY s.id, s.txn_no, s.created_at, i.medicine_id, i.description ORDER BY s.id DESC LIMIT 60', [$id]) as $r): ?><tr><td><?= e(substr($r['created_at'], 0, 10)) ?></td><td><a href="sale.php?id=<?= (int)$r['id'] ?>"><?= e($r['txn_no']) ?></a></td><td><?= e($r['description']) ?></td><td class="r"><?= (int)$r['qty'] ?></td></tr><?php endforeach ?></table></section><?php endif ?></div>
<form method="post" class="panel"><h2><?= $id ? 'Edit customer' : 'Add customer' ?></h2><?= csrf_field() ?>
<?= field('Name', 'name', $f['name'], ['required' => true, 'maxlength' => 150]) ?><?= field('Phone', 'phone', $f['phone'], ['maxlength' => 40]) ?><?= field('Email', 'email', $f['email'], ['type' => 'email', 'maxlength' => 150]) ?><?= field('Date of birth', 'date_of_birth', $f['date_of_birth'], ['type' => 'date', 'max' => date('Y-m-d')]) ?>
<?= field('Allergies', 'allergies', $f['allergies'], ['maxlength' => 255, 'hint' => 'Shown at the till when this customer is chosen']) ?>
<label class="field"><span>Notes</span><textarea name="notes" rows="3" maxlength="2000"><?= e($f['notes']) ?></textarea></label>
<?= $id ? check('Active', 'active', (bool)$f['active']) : '' ?><button class="btn main">Save</button><?= $id ? ' <a class="btn" href="customers.php">Cancel</a>' : '' ?></form></div>
<?php page_footer();
