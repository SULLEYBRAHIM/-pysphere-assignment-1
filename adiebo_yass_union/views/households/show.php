<?php use Ayu\Core\Money; ?>
<div class="page-head">
    <div><h1><?= e($household['name']) ?></h1><p><?= e($household['branch'] ?? 'No branch recorded') ?> · <?= status_badge($household['active'] ? 'active' : 'inactive') ?></p></div>
    <div class="page-actions"><a class="btn btn-ghost" href="<?= e(url('households')) ?>">All households</a></div>
</div>
<div class="split">
<div>
    <section class="card">
        <h2>Members of this household</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Name</th><th>No.</th><th>Relationship</th><th>Phone</th><th>Status</th><th></th></tr></thead>
            <tbody>
            <?php foreach ($members as $m): ?>
                <tr><td><a href="<?= e(url('members/show', ['id' => $m['id']])) ?>"><?= e($m['full_name']) ?></a></td><td><?= e($m['membership_no']) ?></td>
                    <td><?= e($m['relationship']) ?></td><td><?= e($m['phone'] ?? '—') ?></td><td><?= status_badge($m['status']) ?></td>
                    <td class="actions"><?php if ($auth->can('households.manage') && (int) $household['head_member_id'] !== (int) $m['id']): ?>
                        <form method="post" action="<?= e(url('households/unlink')) ?>" data-confirm="Remove <?= e($m['full_name']) ?> from this household?"><?= csrf_field() ?>
                        <input type="hidden" name="household_id" value="<?= (int) $household['id'] ?>"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>"><button class="btn btn-danger btn-sm">Remove</button></form>
                    <?php endif; ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$members): ?><tr><td colspan="6" class="muted">No members linked yet.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <?php if ($auth->can('households.manage') && $unlinked): ?>
    <section class="card">
        <h2>Add a member</h2>
        <form method="post" action="<?= e(url('households/link')) ?>" class="inline-form"><?= csrf_field() ?>
            <input type="hidden" name="household_id" value="<?= (int) $household['id'] ?>">
            <label>Member (not yet in a household)<select name="member_id" required><?php foreach ($unlinked as $id => $label): ?><option value="<?= $id ?>"><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label>Relationship<input name="relationship" required maxlength="60" placeholder="Spouse, child, sibling…" list="relationships"></label>
            <datalist id="relationships"><option>Spouse</option><option>Child</option><option>Parent</option><option>Sibling</option><option>Grandchild</option><option>Dependant</option></datalist>
            <button type="submit">Add</button>
        </form>
    </section>
    <?php endif; ?>
    <?php if ($obligations): ?>
    <section class="card">
        <h2>Household levies</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Campaign</th><th class="num">Due</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($obligations as $o): $bal = max(0, Money::toPesewas($o['amount_due']) - Money::toPesewas($o['paid'])); ?>
                <tr><td><?= e($o['title']) ?></td><td class="num"><?= e(money($o['amount_due'], false)) ?></td><td class="num"><?= e(money($o['paid'], false)) ?></td>
                <td class="num"><?= e(money(Money::toDecimal($bal), false)) ?></td><td><?= $o['status'] === 'waived' ? status_badge('waived') : status_badge($bal ? 'open' : 'paid') ?></td></tr>
            <?php endforeach; ?></tbody>
        </table></div>
    </section>
    <?php endif; ?>
</div>
<aside>
    <section class="card">
        <h2>Household details</h2>
        <?php if ($auth->can('households.manage')): ?>
        <form method="post" action="<?= e(url('households/update')) ?>" class="stack"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $household['id'] ?>">
            <label>Name<input name="name" required maxlength="160" value="<?= e($household['name']) ?>"></label>
            <label>Branch<input name="branch" maxlength="160" value="<?= e($household['branch'] ?? '') ?>"></label>
            <label>Head of household<select name="head_member_id"><option value="">None</option>
                <?php foreach ($memberOptions as $id => $label): ?><option value="<?= $id ?>"<?= selected($household['head_member_id'], $id) ?>><?= e($label) ?></option><?php endforeach; ?></select>
                <span class="hint">Choosing someone from another household moves them here.</span></label>
            <label>Phone<input name="phone" type="tel" value="<?= e($household['phone'] ?? '') ?>"></label>
            <label>Notes<textarea name="notes"><?= e($household['notes'] ?? '') ?></textarea></label>
            <label class="check"><input type="checkbox" name="active" value="1"<?= checked((bool) $household['active']) ?>> Active (charged in new project levies)</label>
            <button type="submit">Save</button>
        </form>
        <?php else: ?>
        <dl class="details"><dt>Head</dt><dd><?= e($household['head'] ?? '—') ?></dd><dt>Phone</dt><dd><?= e($household['phone'] ?? '—') ?></dd></dl>
        <?php endif; ?>
    </section>
</aside>
</div>
