<?php if ($forced): ?>
    <h2>Choose a new password</h2>
    <p class="muted">You signed in with a temporary password. Choose your own before continuing.</p>
<?php else: ?>
    <div class="page-head"><div><h1>Change password</h1><p>Use a password you do not use anywhere else.</p></div></div>
    <section class="card narrow">
<?php endif; ?>
<form method="post" action="<?= e(url('account/password/update')) ?>" class="stack">
    <?= csrf_field() ?>
    <label><?= $forced ? 'Temporary password' : 'Current password' ?><input type="password" name="current_password" required autocomplete="current-password"></label>
    <label>New password<input type="password" name="new_password" required minlength="10" autocomplete="new-password"><span class="hint">At least 10 characters, with upper-case and lower-case letters and a number.</span></label>
    <label>Repeat new password<input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"></label>
    <button type="submit">Save password</button>
</form>
<?php if ($forced): ?>
    <form method="post" action="<?= e(url('logout')) ?>" class="stack"><?= csrf_field() ?><button class="btn-ghost" type="submit">Sign out</button></form>
<?php else: ?>
    </section>
<?php endif; ?>
