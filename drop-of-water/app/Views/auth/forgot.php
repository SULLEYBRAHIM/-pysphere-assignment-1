<div><h1>Reset your password</h1><p class="muted"><?= $ready ? 'We will email you a link that works for one hour.' : 'Email is not set up on this system. Ask the office to reset your password. They will give you a temporary one.' ?></p></div>
<?php if ($ready): ?>
<form class="form" method="post" action="<?= url('/forgot') ?>"><?= csrf_field() ?>
  <?= field('email', 'Email address on your account', ['type' => 'email', 'required' => true, 'attrs' => ['autocomplete' => 'email']]) ?>
  <button class="btn primary wide">Send the link</button>
</form>
<?php endif ?>
<a href="<?= url('/login') ?>">Back to sign in</a>
