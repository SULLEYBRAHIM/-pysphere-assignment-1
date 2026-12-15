<div class="page-head"><div><h1>Audit trail</h1><p>Every sign-in, change, approval, export and receipt view, with who did it and from where. Entries cannot be edited from the application.</p></div></div>
<form class="filters" method="get" action="index.php"><input type="hidden" name="r" value="audit">
    <label>User<select name="user_id"><option value="">Anyone</option><?php foreach ($users as $id => $n): ?><option value="<?= $id ?>"<?= selected($_GET['user_id'] ?? '', $id) ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    <label>Area<select name="action"><option value="">All</option><?php foreach ($actions as $a): ?><option<?= selected($_GET['action'] ?? '', $a) ?>><?= e($a) ?></option><?php endforeach; ?></select></label>
    <label>From<input type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>"></label>
    <label>To<input type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>"></label>
    <button class="btn-ghost">Filter</button>
</form>
<div class="table-wrap"><table>
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Record</th><th>Details</th><th>IP address</th></tr></thead>
    <tbody>
    <?php foreach ($logs as $l): ?>
        <tr><td class="nowrap"><?= fmt_datetime($l['created_at']) ?></td><td><?= e($l['username'] ?? 'system') ?></td><td><code><?= e($l['action']) ?></code></td>
            <td><?= $l['entity_type'] ? e($l['entity_type']) . ($l['entity_id'] ? ' #' . (int) $l['entity_id'] : '') : '—' ?></td>
            <td><small><?= e(mb_strimwidth((string) $l['details'], 0, 160, '…')) ?></small></td><td><small><?= e($l['ip_address'] ?? '') ?></small></td></tr>
    <?php endforeach; ?>
    <?php if (!$logs): ?><tr><td colspan="6" class="muted">No entries.</td></tr><?php endif; ?>
    </tbody>
</table></div>
<?= $view->partial('partials/pagination', ['pager' => $pager]) ?>
