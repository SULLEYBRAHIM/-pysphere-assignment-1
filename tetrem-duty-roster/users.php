<?php
// Login accounts. Each staff login is tied to a staff record so they see their own shifts.
require __DIR__ . '/includes/bootstrap.php';
$me = require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'create') {
            $username = strtolower(trim($_POST['username'] ?? ''));
            $pass = $_POST['password'] ?? '';
            $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff';
            $sid  = (int)($_POST['staff_id'] ?? 0) ?: null;
            if (!preg_match('/^[a-z0-9._-]{3,50}$/', $username)) { throw new RuntimeException('Usernames are 3–50 letters, numbers, dots, dashes or underscores.'); }
            if (strlen($pass) < 8) { throw new RuntimeException('The starting password needs at least 8 characters.'); }
            if ($role === 'staff' && !$sid) { throw new RuntimeException('Pick the staff member this login belongs to.'); }
            q('INSERT INTO users (staff_id, username, password_hash, role, must_change_password) VALUES (?,?,?,?,1)',
              [$sid, $username, password_hash($pass, PASSWORD_DEFAULT), $role]);
            audit('user_create', "$username ($role)");
            flash('success', "Login $username created. They will be asked to change the password at first sign-in.");
        } elseif ($action === 'reset') {
            $pass = $_POST['password'] ?? '';
            if (strlen($pass) < 8) { throw new RuntimeException('The new password needs at least 8 characters.'); }
            q('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), (int)$_POST['id']]);
            audit('user_reset', '#' . (int)$_POST['id']);
            flash('success', 'Password reset. The user must change it at next sign-in.');
        } elseif ($action === 'role') {
            $id = (int)$_POST['id'];
            if ($id === (int)$me['id']) { throw new RuntimeException('You cannot change your own role.'); }
            q('UPDATE users SET role = ? WHERE id = ?', [($_POST['role'] ?? '') === 'admin' ? 'admin' : 'staff', $id]);
            flash('success', 'Role changed.');
        } elseif ($action === 'delete') {
            $id = (int)$_POST['id'];
            if ($id === (int)$me['id']) { throw new RuntimeException('You cannot delete your own login.'); }
            q('DELETE FROM users WHERE id = ?', [$id]);
            audit('user_delete', "#$id");
            flash('success', 'Login deleted. The staff record and roster are untouched.');
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('error', $ex->getCode() === '23000' ? 'That username is taken, or that staff member already has a login.' : $ex->getMessage());
    }
    redirect('users.php');
}

$users = q('SELECT u.*, s.full_name FROM users u LEFT JOIN staff s ON s.id = u.staff_id ORDER BY u.role, u.username')->fetchAll();
$free  = q("SELECT s.id, s.full_name FROM staff s LEFT JOIN users u ON u.staff_id = s.id WHERE u.id IS NULL AND s.status = 'active' ORDER BY s.full_name")->fetchAll();
$pre   = (int)($_GET['staff_id'] ?? 0);

$pageTitle = 'Users';
require __DIR__ . '/includes/header.php';
?>
<h1>User logins</h1>
<div class="grid-side">
  <section class="card">
    <table class="table">
      <thead><tr><th>Username</th><th>Staff member</th><th>Role</th><th>Last sign-in</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $x): ?>
        <tr>
          <td><?= e($x['username']) ?><?= $x['must_change_password'] ? ' <span class="pill pill-amber">new password due</span>' : '' ?></td>
          <td><?= e($x['full_name'] ?? '—') ?></td>
          <td>
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $x['id'] ?>">
              <select name="role" onchange="this.form.submit()" <?= (int)$x['id'] === (int)$me['id'] ? 'disabled' : '' ?>>
                <option value="staff">Staff</option><option value="admin" <?= $x['role'] === 'admin' ? 'selected' : '' ?>>In-charge</option></select>
              <input type="hidden" name="action" value="role"></form>
          </td>
          <td class="small"><?= e($x['last_login'] ?? 'never') ?></td>
          <td class="actions">
            <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $x['id'] ?>">
              <input type="password" name="password" placeholder="New password" minlength="8" class="note-input" required>
              <button name="action" value="reset" class="btn btn-light btn-sm">Reset</button></form>
            <?php if ((int)$x['id'] !== (int)$me['id']): ?>
            <form method="post" class="inline-form" data-confirm="Delete login <?= e($x['username']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $x['id'] ?>">
              <button name="action" value="delete" class="btn btn-danger-light btn-sm">Delete</button></form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </section>
  <form method="post" class="card">
    <h2>New login</h2>
    <?= csrf_field() ?><input type="hidden" name="action" value="create">
    <label>Staff member <select name="staff_id"><option value="">— none (admin only) —</option>
      <?php foreach ($free as $s): ?><option value="<?= $s['id'] ?>" <?= $pre === (int)$s['id'] ? 'selected' : '' ?>><?= e($s['full_name']) ?></option><?php endforeach; ?></select></label>
    <label>Username <input name="username" required pattern="[A-Za-z0-9._\-]{3,50}" placeholder="e.g. afia.mensah"></label>
    <label>Starting password <input name="password" required minlength="8"></label>
    <label>Role <select name="role"><option value="staff">Staff (sees roster, requests leave)</option><option value="admin">In-charge (edits roster, approves leave)</option></select></label>
    <button class="btn btn-primary">Create login</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
