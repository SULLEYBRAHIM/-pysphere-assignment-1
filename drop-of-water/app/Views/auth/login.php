<div><h1>Sign in</h1><p class="muted">Members can use their Member ID or phone number.</p></div>
<form class="form" method="post" action="<?= url('/login') ?>"><?= csrf_field() ?>
  <?= field('login', 'Username, Member ID or phone', ['required' => true, 'attrs' => ['autocomplete' => 'username', 'autocapitalize' => 'none', 'autofocus' => '']]) ?>
  <?= field('password', 'Password', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?>
  <button class="btn primary wide">Sign in</button>
</form>
<a href="<?= url('/forgot') ?>">Forgot your password?</a>
