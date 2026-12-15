<div class="page-head">
    <div><h1>Members</h1><p>Register of union members, their status and contribution eligibility.</p></div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('members/export', array_intersect_key($_GET, array_flip(['q', 'status', 'branch'])))) ?>">Export CSV</a>
        <?php if ($auth->can('members.manage')): ?><a class="btn" href="<?= e(url('members/create')) ?>">Register member</a><?php endif; ?>
    </div>
</div>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="r" value="members">
    <label>Search<input name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Name, number or phone"></label>
    <label>Status<select name="status">
        <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'deceased' => 'Deceased', 'all' => 'All'] as $k => $v): ?>
            <option value="<?= $k ?>"<?= selected($_GET['status'] ?? 'active', $k) ?>><?= $v ?></option>
        <?php endforeach; ?></select></label>
    <label>Branch<select name="branch"><option value="">All branches</option>
        <?php foreach ($branches as $b): ?><option<?= selected($_GET['branch'] ?? '', $b) ?>><?= e($b) ?></option><?php endforeach; ?></select></label>
    <button class="btn-ghost" type="submit">Filter</button>
</form>
<div class="table-wrap">
<table>
    <thead><tr><th>No.</th><th>Name</th><th>Phone</th><th>Branch</th><th>Household</th><th>Joined</th><th>Status</th><th>Eligible</th></tr></thead>
    <tbody>
    <?php foreach ($members as $m): ?>
        <tr>
            <td class="nowrap"><?= e($m['membership_no']) ?></td>
            <td><a href="<?= e(url('members/show', ['id' => $m['id']])) ?>"><?= e($m['full_name']) ?></a></td>
            <td class="nowrap"><?= e($m['phone'] ?? '—') ?></td>
            <td><?= e($m['family_branch'] ?? '—') ?></td>
            <td><?= e($m['household'] ?? '—') ?></td>
            <td class="nowrap"><?= fmt_date($m['joined_on']) ?></td>
            <td><?= status_badge($m['status']) ?></td>
            <td><?= $m['contribution_eligible'] ? 'Yes' : '<span class="muted">No</span>' ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$members): ?><tr><td colspan="8"><?= $view->partial('partials/empty', ['message' => 'No members match these filters.']) ?></td></tr><?php endif; ?>
    </tbody>
</table>
</div>
<?= $view->partial('partials/pagination', ['pager' => $pager]) ?>
