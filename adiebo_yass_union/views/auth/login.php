<h2>Sign in</h2>
<form method="post" action="<?= e(url('login/submit')) ?>" class="stack">
    <?= csrf_field() ?>
    <label>Username<input name="username" required autocomplete="username" autofocus value="<?= e(old('username')) ?>"></label>
    <label>Password<input type="password" name="password" required autocomplete="current-password"></label>
    <button type="submit">Sign in</button>
</form>
<p class="muted center-text"><small>Forgotten your password? Ask the system administrator to issue a temporary one.</small></p>
