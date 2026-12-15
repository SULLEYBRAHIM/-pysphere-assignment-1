<?php $u = $edit; ?>
<div class="page-head"><div><h1>User accounts</h1><p>Officers sign in with their own accounts. New accounts and reset passwords get a one-time temporary password that must be changed at first sign-in.</p></div></div>
<?php if ($secret): ?>
<div class="flash flash-warning" role="alert">Temporary password for <strong><?= e($secret['username']) ?></strong>: <span class="secret"><?= e($secret['password']) ?></span><br>Copy it now and hand it over in person. It will not be shown again.</div>
<?php endif; ?>
<details class="panel" id="new"<?= $u || old('username') !== '' ? ' open' : '' ?>><summary><?= $u ? 'Edit ' . e($u['username']) : 'Create an account' ?></summary><div>
    <form method="post" action="<?= e(url($u ? 'users/update' : 'users/store')) ?>"><?= csrf_field() ?>
        <?php if ($u): ?><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <label>Username<input name="username" <?= $u ? 'disabled' : 'required' ?> pattern="[A-Za-z0-9._-]{3,60}" value="<?= e($u['username'] ?? old('username')) ?>"></label>
            <label>Full name<input name="full_name" required maxlength="150" value="<?= e($u['full_name'] ?? old('full_name')) ?>"></label>
            <label>Email<input type="email" name="email" maxlength="150" value="<?= e($u['email'] ?? old('email')) ?>"></label>
            <label>Role<select name="role"><?php foreach ($roles as $k => $l): ?><option value="<?= $k ?>"<?= selected($u['role'] ?? old('role', 'secretary'), $k) ?>><?= e($l) ?></option><?php endforeach; ?></select></label>
            <label>Linked member record<select name="member_id"><option value="">None</option><?php foreach ($members as $id => $n): ?><option value="<?= $id ?>"<?= selected($u['member_id'] ?? old('member_id'), $id) ?>><?= e($n) ?></option><?php endforeach; ?></select><span class="hint">Required for member self-service accounts.</span></label>
        </div>
        <div class="form-actions"><button type="submit"><?= $u ? 'Save changes' : 'Create account' ?></button><?php if ($u): ?><a class="btn btn-ghost" href="<?= e(url('users')) ?>">Cancel</a><?php endif; ?></div>
    </form>
</div></details>
<div class="table-wrap"><table>
    <thead><tr><th>Username</th><th>Name</th><th>Role</th><th>Last sign-in</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($users as $x): $locked = $x['locked_until'] && strtotime($x['locked_until']) > time(); ?>
        <tr>
            <td><?= e($x['username']) ?></td>
            <td><?= e($x['full_name']) ?><?= $x['member_name'] ? '<br><small class="muted">Member: ' . e($x['member_name']) . '</small>' : '' ?></td>
            <td><?= e($roles[$x['role']] ?? $x['role']) ?></td>
            <td class="nowrap"><?= fmt_datetime($x['last_login_at']) ?></td>
            <td><?= status_badge($x['active'] ? 'active' : 'inactive') ?> <?= $locked ? status_badge('locked') : '' ?> <?= $x['must_change_password'] ? '<span class="badge badge-warn">Temp. password</span>' : '' ?></td>
            <td class="actions">
                <a class="btn btn-ghost btn-sm" href="<?= e(url('users', ['edit' => $x['id']])) ?>">Edit</a>
                <form method="post" action="<?= e(url('users/reset')) ?>" data-confirm="Issue a new temporary password for <?= e($x['username']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn btn-ghost btn-sm">Reset password</button></form>
                <?php if ($locked): ?><form method="post" action="<?= e(url('users/unlock')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn btn-ghost btn-sm">Unlock</button></form><?php endif; ?>
                <?php if ((int) $x['id'] !== (int) $user['id']): ?><form method="post" action="<?= e(url('users/toggle')) ?>" data-confirm="<?= $x['active'] ? 'Deactivate' : 'Reactivate' ?> <?= e($x['username']) ?>?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn <?= $x['active'] ? 'btn-danger' : 'btn-ghost' ?> btn-sm"><?= $x['active'] ? 'Deactivate' : 'Reactivate' ?></button></form><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table></div>
<details class="panel" id="roles"><summary>What each role can do</summary><div>
    <div class="table-wrap"><table>
        <thead><tr><th>Permission</th><?php foreach ($roles as $k => $l): ?><th><?= e(ucfirst($k)) ?></th><?php endforeach; ?></tr></thead>
        <tbody><?php foreach ($matrix as $perm => $allowed): ?><tr><td><?= e($perm) ?></td><?php foreach ($roles as $k => $l): ?><td><?= in_array($k, $allowed, true) ? '✓' : '' ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody>
    </table></div>
    <p class="muted">Regardless of role, nobody can confirm a payment they recorded, approve a reversal or expense they requested, or pay out an expense they approved.</p>
</div></details>
