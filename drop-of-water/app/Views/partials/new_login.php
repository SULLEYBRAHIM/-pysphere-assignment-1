<?php if ($new_login): ?>
<div class="card" style="border-color:var(--aqua)"><header><h2>Login for <?= e($new_login['name']) ?></h2></header><div class="body form">
  <p>Give these to them now. The password is shown once and must be changed at first sign-in.</p>
  <dl class="rows" style="max-width:420px"><div><dt>Username</dt><dd><?= e($new_login['username']) ?></dd></div><div><dt>Temporary password</dt><dd style="font-size:1.2rem;letter-spacing:.03em"><?= e($new_login['password']) ?></dd></div></dl>
</div></div>
<?php endif ?>
