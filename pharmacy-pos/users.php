<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login('admin');
$id = (int)get('id');
if (is_post()) {
    try {
        $role = post('role');
        if (!isset(ROLES[$role])) throw new UserError('Choose a role.');
        $username = required(post('username'), 'Username', 50);
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $username)) throw new UserError('Usernames use letters, digits, dots, dashes and underscores.');
        $d = ['username' => $username, 'full_name' => required(post('full_name'), 'Full name', 100), 'role' => $role, 'active' => (int)(!$id || post('active') === '1')];
        $pw = $_POST['password'] ?? '';
        if (!$id || $pw !== '') {
            check_new_password($pw, $username);
            $d['password_hash'] = password_hash($pw, PASSWORD_BCRYPT);
            $d['must_change_password'] = 1;
        }
        if ($id === (int)$u['id'] && ($role !== 'admin' || !$d['active'])) throw new UserError('You cannot remove your own administrator access.');
        if ($id === (int)$u['id'] && $pw !== '') throw new UserError('Change your own password from your profile.');
        $id ? update('users', $id, $d) : insert('users', $d);
        audit('user_saved', "$username ($role" . ($d['active'] ? '' : ', inactive') . ')' . ($pw !== '' ? ', password set' : ''));
        flash('User saved.');
        redirect('users.php');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    } catch (PDOException $ex) {
        if (!is_duplicate($ex)) throw $ex;
        flash('That username is taken.', 'err');
    }
    redirect('users.php' . ($id ? "?id=$id" : ''));
}
$f = ($id ? row('SELECT * FROM users WHERE id=?', [$id]) : null) ?? ['username' => '', 'full_name' => '', 'role' => 'cashier', 'active' => 1];
page_header('Users'); ?>
<div class="side-form"><section class="panel"><table><tr><th>Name</th><th>Username</th><th>Role</th><th>Status</th></tr>
<?php foreach (rows('SELECT * FROM users ORDER BY active DESC, full_name') as $r): ?><tr><td><a href="?id=<?= (int)$r['id'] ?>"><?= e($r['full_name']) ?></a></td><td><?= e($r['username']) ?></td><td><?= e(ROLES[$r['role']]) ?></td><td><?= $r['active'] ? '<span class="tag good">Active</span>' : '<span class="tag">Inactive</span>' ?></td></tr><?php endforeach ?></table></section>
<form method="post" class="panel"><h2><?= $id ? 'Edit user' : 'Add user' ?></h2><?= csrf_field() ?>
<?= field('Full name', 'full_name', $f['full_name'], ['required' => true, 'maxlength' => 100]) ?><?= field('Username', 'username', $f['username'], ['required' => true, 'maxlength' => 50, 'autocomplete' => 'off']) ?><?= select('Role', 'role', ROLES, $f['role']) ?>
<?= field($id ? 'Reset password' : 'Temporary password', 'password', '', ['type' => 'password', 'minlength' => 8, 'required' => !$id, 'autocomplete' => 'new-password', 'hint' => ($id ? 'Leave blank to keep it. ' : '') . 'They must change it when they next sign in']) ?>
<?= $id ? check('Active', 'active', (bool)$f['active']) : '' ?><button class="btn main">Save</button><?= $id ? ' <a class="btn" href="users.php">Cancel</a>' : '' ?></form></div>
<?php page_footer();
