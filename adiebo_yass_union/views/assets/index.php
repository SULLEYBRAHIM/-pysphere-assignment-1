<?php $a = $edit ?? []; $v = fn ($k, $d = '') => old($k, (string) ($a[$k] ?? $d)); ?>
<div class="page-head"><div><h1>Asset register</h1><p>Union property, where it is kept and who is responsible. Value of assets in use: <strong><?= e(money($total)) ?></strong>.</p></div></div>
<?php if ($auth->can('assets.manage')): ?>
<details class="panel" id="new"<?= $edit || old('name') !== '' ? ' open' : '' ?>><summary><?= $edit ? 'Edit ' . e($edit['name']) : 'Add an asset' ?></summary><div>
    <form method="post" action="<?= e(url($edit ? 'assets/update' : 'assets/store')) ?>"><?= csrf_field() ?>
        <?php if ($edit): ?><input type="hidden" name="id" value="<?= (int) $edit['id'] ?>"><?php endif; ?>
        <div class="form-grid">
            <label>Asset tag<input name="asset_tag" maxlength="40" value="<?= e($v('asset_tag')) ?>"></label>
            <label>Name<input name="name" required maxlength="180" value="<?= e($v('name')) ?>"></label>
            <label>Location<input name="location" maxlength="180" value="<?= e($v('location')) ?>"></label>
            <label>Custodian<input name="custodian" maxlength="150" value="<?= e($v('custodian')) ?>"></label>
            <label>Cost (GH₵)<input name="cost" inputmode="decimal" value="<?= e($v('cost', '0.00')) ?>"></label>
            <label>Acquired on<input type="date" name="acquired_on" value="<?= e($v('acquired_on')) ?>"></label>
            <label>Condition<select name="condition"><?php foreach ($conditions as $k => $l): ?><option value="<?= $k ?>"<?= selected($v('condition', 'good'), $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
            <label class="full">Description<textarea name="description"><?= e($v('description')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit"><?= $edit ? 'Save changes' : 'Add asset' ?></button><?php if ($edit): ?><a class="btn btn-ghost" href="<?= e(url('assets')) ?>">Cancel</a><?php endif; ?></div>
    </form>
</div></details>
<?php endif; ?>
<div class="table-wrap"><table>
    <thead><tr><th>Tag</th><th>Asset</th><th>Location</th><th>Custodian</th><th>Acquired</th><th class="num">Cost</th><th>Condition</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($assets as $x): ?>
        <tr><td><?= e($x['asset_tag'] ?? '—') ?></td><td><?= e($x['name']) ?><?= $x['description'] ? '<br><small class="muted">' . e($x['description']) . '</small>' : '' ?></td>
            <td><?= e($x['location'] ?? '—') ?></td><td><?= e($x['custodian'] ?? '—') ?></td><td class="nowrap"><?= fmt_date($x['acquired_on']) ?></td>
            <td class="num"><?= e(money($x['cost'], false)) ?></td><td><?= status_badge($x['condition']) ?></td>
            <td class="actions"><?php if ($auth->can('assets.manage')): ?><a class="btn btn-ghost btn-sm" href="<?= e(url('assets', ['edit' => $x['id']])) ?>">Edit</a><?php endif; ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$assets): ?><tr><td colspan="8"><?= $view->partial('partials/empty', ['message' => 'No assets recorded.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
