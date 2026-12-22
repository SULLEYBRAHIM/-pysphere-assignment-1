<h1>Choose a new password</h1>
<form class="form" method="post" action="<?= url('/reset/' . $token) ?>"><?= csrf_field() ?>
  <?= field('password', 'New password', ['type' => 'password', 'required' => true, 'hint' => 'At least 10 characters, with a number.', 'attrs' => ['autocomplete' => 'new-password']]) ?>
  <?= field('password_confirm', 'New password again', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password']]) ?>
  <button class="btn primary wide">Save password</button>
</form>
