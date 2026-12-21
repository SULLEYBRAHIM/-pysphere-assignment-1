<?php
require __DIR__ . '/includes/bootstrap.php';
if (user()) redirect('dashboard.php');
$error = '';
if (is_post()) {
    try {
        $u = check_credentials(post('username'), $_POST['password'] ?? '');
        session_regenerate_id(true);
        unset($_SESSION['csrf']);
        $_SESSION['uid'] = (int)$u['id'];
        $_SESSION['pw'] = pw_stamp($u['password_hash']);
        audit('login');
        redirect($u['role'] === 'cashier' ? 'pos.php' : 'dashboard.php');
    } catch (UserError $ex) {
        $error = $ex->getMessage();
    }
}
page_head('Sign in', 'login'); ?>
<main class="signin">
  <img src="assets/icon.svg" alt="" width="44" height="44">
  <h1><?= e(setting('store_name')) ?></h1>
  <?php if ($error): ?><div class="flash err" role="alert"><?= e($error) ?></div><?php endif ?>
  <form method="post">
    <?= csrf_field() ?>
    <?= field('Username', 'username', post('username'), ['required' => true, 'autofocus' => true, 'autocomplete' => 'username']) ?>
    <?= field('Password', 'password', '', ['type' => 'password', 'required' => true, 'autocomplete' => 'current-password']) ?>
    <button class="btn main wide">Sign in</button>
  </form>
</main>
</body></html>
