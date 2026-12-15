<div class="page-head"><div><h1>Expenses</h1><p>Requests need <?= $required ?> approval<?= $required > 1 ? 's' : '' ?> from officers other than the requester. Whoever approves cannot also pay it out.</p></div></div>
<?php if ($auth->can('expenses.request')): ?>
<details class="panel" id="new"<?= old('payee') !== '' ? ' open' : '' ?>>
    <summary>New expense request</summary>
    <div>
    <form method="post" action="<?= e(url('expenses/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Fund<select name="fund_id" required><?php foreach ($funds as $id => $n): ?><option value="<?= $id ?>"<?= selected(old('fund_id'), $id) ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label>Payee<input name="payee" required maxlength="150" value="<?= e(old('payee')) ?>"></label>
            <label>Amount (GH₵)<input name="amount" required inputmode="decimal" value="<?= e(old('amount')) ?>"></label>
            <label>Welfare event<select name="welfare_event_id"><option value="">Not linked</option><?php foreach ($welfare as $id => $n): ?><option value="<?= $id ?>"<?= selected(old('welfare_event_id'), $id) ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label class="full">Purpose<textarea name="description" required maxlength="5000"><?= e(old('description')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Submit request</button></div>
    </form>
    </div>
</details>
<?php endif; ?>
<nav class="tabs">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'approved' => 'Approved, unpaid', 'paid' => 'Paid', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'] as $k => $l): ?>
        <a class="<?= (string) $status === $k ? 'active' : '' ?>" href="<?= e(url('expenses', ['status' => $k])) ?>"><?= $l ?></a>
    <?php endforeach; ?>
</nav>
<div class="table-wrap"><table>
    <thead><tr><th>#</th><th>Requested</th><th>Fund</th><th>Payee</th><th>Purpose</th><th class="num">Amount</th><th>Approvals</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($expenses as $x): ?>
        <tr>
            <td><a href="<?= e(url('expenses/show', ['id' => $x['id']])) ?>"><?= (int) $x['id'] ?></a></td>
            <td class="nowrap"><?= fmt_date($x['requested_at']) ?><br><small class="muted"><?= e($x['requester']) ?></small></td>
            <td><?= e($x['fund']) ?></td>
            <td><?= e($x['payee']) ?></td>
            <td><a href="<?= e(url('expenses/show', ['id' => $x['id']])) ?>"><?= e(mb_strimwidth($x['description'], 0, 70, '…')) ?></a></td>
            <td class="num"><?= e(money($x['amount'], false)) ?></td>
            <td><?= (int) $x['approvals'] ?> / <?= $required ?><?= $x['status'] === 'pending' && !$x['my_decision'] && (int) $x['requested_by'] !== (int) $user['id'] && $auth->can('expenses.approve') ? ' <span class="badge badge-warn">your turn</span>' : '' ?></td>
            <td><?= status_badge($x['status']) ?></td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$expenses): ?><tr><td colspan="8"><?= $view->partial('partials/empty', ['message' => 'No expense requests.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
<?= $view->partial('partials/pagination', ['pager' => $pager]) ?>
