<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) { redirect('dashboard.php'); }

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $_SESSION['login_fails'] = $_SESSION['login_fails'] ?? 0;
    if ($_SESSION['login_fails'] >= 5 && time() - ($_SESSION['login_last_fail'] ?? 0) < 300) {
        $error = 'Too many failed attempts. Wait five minutes and try again.';
    } elseif (attempt_login(trim($_POST['username'] ?? ''), $_POST['password'] ?? '')) {
        unset($_SESSION['login_fails'], $_SESSION['login_last_fail']);
        audit('login', 'Signed in');
        redirect('dashboard.php');
    } else {
        $_SESSION['login_fails']++;
        $_SESSION['login_last_fail'] = time();
        $error = 'Wrong username or password.';
    }
}
$pageTitle = 'Sign in';
require __DIR__ . '/includes/header.php';
?>
<div class="login-wrap">
  <form method="post" class="card login-card">
    <div class="login-head">
      <span class="brand-mark big">+</span>
      <h1><?= e(setting('facility_name')) ?></h1>
      <p class="muted">Duty roster · <?= e(setting('facility_location')) ?></p>
    </div>
    <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
    <?= csrf_field() ?>
    <label>Username <input name="username" required autofocus autocomplete="username" value="<?= e($_POST['username'] ?? '') ?>"></label>
    <label>Password <input type="password" name="password" required autocomplete="current-password"></label>
    <button class="btn btn-primary block">Sign in</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
