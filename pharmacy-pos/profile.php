<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (is_post()) {
    try {
        // Goes through the lockout too, so a borrowed session can't guess the password.
        check_credentials($u['username'], $_POST['current'] ?? '');
        $new = $_POST['new'] ?? '';
        if ($new !== ($_POST['again'] ?? '')) throw new UserError('The two new passwords do not match.');
        if ($new === $_POST['current']) throw new UserError('The new password must be different.');
        check_new_password($new, $u['username']);
        $hash = password_hash($new, PASSWORD_BCRYPT);
        update('users', $u['id'], ['password_hash' => $hash, 'must_change_password' => 0]);
        session_regenerate_id(true);
        $_SESSION['pw'] = pw_stamp($hash);
        audit('password_changed');
        flash('Password changed.');
        redirect('dashboard.php');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
        redirect('profile.php');
    }
}
page_header('Change password'); ?>
<form method="post" class="panel narrow">
  <?php if ($u['must_change_password']): ?><p>Choose your own password before you start.</p><?php endif ?>
  <?= csrf_field() ?>
  <?= field('Current password', 'current', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
  <?= field('New password', 'new', '', ['type' => 'password', 'required' => true, 'minlength' => 8, 'autocomplete' => 'new-password', 'hint' => 'At least 8 characters']) ?>
  <?= field('New password again', 'again', '', ['type' => 'password', 'required' => true, 'minlength' => 8, 'autocomplete' => 'new-password']) ?>
  <button class="btn main">Change password</button>
</form>
<?php page_footer();
