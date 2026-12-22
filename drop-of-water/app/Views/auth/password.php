<div class="head"><h1>Change password</h1></div>
<section class="card" style="max-width:520px"><form class="body form" method="post" action="<?= url('/account/password') ?>"><?= csrf_field() ?>
  <?= field('current_password', 'Current password', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'current-password']]) ?>
  <?= field('password', 'New password', ['type' => 'password', 'required' => true, 'hint' => 'At least 10 characters, with a number.', 'attrs' => ['autocomplete' => 'new-password']]) ?>
  <?= field('password_confirm', 'New password again', ['type' => 'password', 'required' => true, 'attrs' => ['autocomplete' => 'new-password']]) ?>
  <div><button class="btn primary">Change password</button></div>
</form></section>
