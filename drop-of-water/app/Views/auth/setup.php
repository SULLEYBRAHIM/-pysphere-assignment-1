<div><h1>Set up the system</h1><p class="muted">Register the first Super Administrator. This page closes for good once that account exists.</p></div>
<div class="alert"><?= icon('key-round') ?><span>To prove you control this server, open <b>storage/setup-code.txt</b> in the project folder and copy the code into the first box.</span></div>
<form class="form" method="post" action="<?= url('/setup') ?>"><?= csrf_field() ?>
  <?= field('setup_code', 'Setup code', ['required' => true, 'attrs' => ['autocomplete' => 'off', 'placeholder' => 'XXXX-XXXX-XXXX']]) ?>
  <?= field('full_name', 'Full name', ['required' => true, 'attrs' => ['autocomplete' => 'name']]) ?>
  <div class="cols"><?= field('username', 'Username', ['required' => true, 'attrs' => ['autocomplete' => 'username', 'autocapitalize' => 'none']]) ?><?= field('phone', 'Phone number', ['type' => 'tel', 'required' => true, 'attrs' => ['placeholder' => '024 123 4567']]) ?></div>
  <?= field('email', 'Email address', ['type' => 'email', 'required' => true]) ?>
  <div class="cols"><?= field('password', 'Password', ['type' => 'password', 'required' => true, 'hint' => 'At least 10 characters, with a number.', 'attrs' => ['autocomplete' => 'new-password']]) ?>
  <?= field('password_confirm', 'Password again', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password']]) ?></div>
  <?= toggle('demo', 'Load demonstration data', false, 'Adds 24 invented members, 4 staff and five months of payments. Their passwords are public, so never use this on a live system.') ?>
  <button class="btn primary wide">Create the account</button>
</form>
