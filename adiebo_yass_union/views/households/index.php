<div class="page-head">
    <div><h1>Households</h1><p>Project levies are charged once per active household.</p></div>
</div>
<?php if ($auth->can('households.manage')): ?>
<details class="panel" id="new"<?= old('name') !== '' ? ' open' : '' ?>>
    <summary>Add a household</summary>
    <div>
    <form method="post" action="<?= e(url('households/store')) ?>">
        <?= csrf_field() ?>
        <div class="form-grid">
            <label>Household name<input name="name" required maxlength="160" value="<?= e(old('name')) ?>"></label>
            <label>Branch<input name="branch" maxlength="160" value="<?= e(old('branch')) ?>"></label>
            <label>Head of household<select name="head_member_id"><option value="">Choose later</option>
                <?php foreach ($memberOptions as $id => $label): ?><option value="<?= $id ?>"<?= selected(old('head_member_id'), $id) ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label>Phone<input name="phone" type="tel" value="<?= e(old('phone')) ?>"></label>
            <label class="full">Notes<textarea name="notes"><?= e(old('notes')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Create household</button></div>
    </form>
    </div>
</details>
<?php endif; ?>
<form class="filters" method="get" action="index.php"><input type="hidden" name="r" value="households">
    <label>Search<input name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name or branch"></label><button class="btn-ghost">Search</button></form>
<div class="table-wrap"><table>
    <thead><tr><th>Household</th><th>Branch</th><th>Head</th><th class="num">Members</th><th>Phone</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($households as $h): ?>
        <tr><td><a href="<?= e(url('households/show', ['id' => $h['id']])) ?>"><?= e($h['name']) ?></a></td><td><?= e($h['branch'] ?? '—') ?></td>
            <td><?= e($h['head'] ?? '—') ?></td><td class="num"><?= (int) $h['member_count'] ?></td><td><?= e($h['phone'] ?? '—') ?></td>
            <td><?= status_badge($h['active'] ? 'active' : 'inactive') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$households): ?><tr><td colspan="6"><?= $view->partial('partials/empty', ['message' => 'No households yet.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
