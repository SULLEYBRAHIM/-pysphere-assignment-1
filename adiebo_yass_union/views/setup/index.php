<h2>First-time setup</h2>
<p class="muted">This creates the database tables and your administrator account. It only works from this computer and only while no accounts exist.</p>
<form method="post" action="<?= e(url('setup/run')) ?>" class="stack">
    <?= csrf_field() ?>
    <div class="form-grid">
        <label>Organisation name<input name="org_name" required maxlength="120" value="<?= e(old('org_name', 'Adiebo Yass Union')) ?>"></label>
        <label>Motto<input name="org_motto" maxlength="120" value="<?= e(old('org_motto', 'Union with Integrity')) ?>"></label>
        <label>Administrator username<input name="username" required pattern="[a-z0-9._-]{3,60}" autocomplete="username" value="<?= e(old('username', 'admin')) ?>"><span class="hint">Lower-case letters, numbers, dots or dashes.</span></label>
        <label>Your full name<input name="full_name" required maxlength="150" value="<?= e(old('full_name')) ?>"></label>
        <label>Password<input type="password" name="password" required minlength="10" autocomplete="new-password"><span class="hint">10+ characters with upper-case, lower-case and a number.</span></label>
        <label>Repeat password<input type="password" name="confirm_password" required minlength="10" autocomplete="new-password"></label>
    </div>
    <p class="muted">Database migrations: <?php foreach ($migrations as $m): ?><?= e($m['version']) ?> <?= $m['applied'] ? '(applied)' : '(will be applied)' ?> <?php endforeach; ?></p>
    <button type="submit">Install and sign in</button>
</form>
