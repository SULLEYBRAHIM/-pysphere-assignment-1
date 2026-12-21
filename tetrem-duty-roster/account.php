<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cur = $_POST['current'] ?? '';
    $new = $_POST['new'] ?? '';
    $row = q('SELECT password_hash FROM users WHERE id = ?', [$u['id']])->fetch();
    if (!password_verify($cur, $row['password_hash'])) {
        flash('error', 'Your current password is wrong.');
    } elseif (strlen($new) < 8) {
        flash('error', 'The new password needs at least 8 characters.');
    } elseif ($new !== ($_POST['confirm'] ?? '')) {
        flash('error', 'The two new passwords do not match.');
    } elseif ($new === $cur) {
        flash('error', 'Choose a password different from the current one.');
    } else {
        q('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]);
        audit('password', 'Changed own password');
        flash('success', 'Password changed.');
        redirect('dashboard.php');
    }
    redirect('account.php');
}
$pageTitle = 'My account';
require __DIR__ . '/includes/header.php';
?>
<h1>My account</h1>
<div class="grid-2">
  <div class="card">
    <h2>Details</h2>
    <dl class="dl">
      <dt>Username</dt><dd><?= e($u['username']) ?></dd>
      <dt>Name</dt><dd><?= e($u['full_name'] ?? '—') ?></dd>
      <dt>Role</dt><dd><?= $u['role'] === 'admin' ? 'In-charge (admin)' : 'Staff' ?></dd>
      <dt>Last sign-in</dt><dd><?= e($u['last_login'] ?? '—') ?></dd>
    </dl>
  </div>
  <form method="post" class="card">
    <h2>Change password</h2>
    <?= csrf_field() ?>
    <label>Current password <input type="password" name="current" required autocomplete="current-password"></label>
    <label>New password (8+ characters) <input type="password" name="new" required minlength="8" autocomplete="new-password"></label>
    <label>Repeat new password <input type="password" name="confirm" required minlength="8" autocomplete="new-password"></label>
    <button class="btn btn-primary">Save password</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
