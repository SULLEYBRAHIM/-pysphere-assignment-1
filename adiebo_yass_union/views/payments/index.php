<?php use Ayu\Services\PaymentService; $q = array_intersect_key($_GET, array_flip(['status', 'method', 'q', 'from', 'to', 'campaign_id'])); ?>
<div class="page-head">
    <div><h1>Payments</h1><p>Every payment is recorded as pending and becomes final only when a different officer confirms it.</p></div>
    <div class="page-actions">
        <a class="btn btn-ghost" href="<?= e(url('payments/export', $q)) ?>">Export CSV</a>
        <?php if ($auth->can('payments.record')): ?><a class="btn btn-gold" href="<?= e(url('payments/create')) ?>">Record payment</a><?php endif; ?>
    </div>
</div>
<nav class="tabs">
    <?php foreach (['' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'rejected' => 'Rejected', 'reversed' => 'Reversed'] as $k => $l): ?>
        <a class="<?= ($_GET['status'] ?? '') === $k ? 'active' : '' ?>" href="<?= e(url('payments', ['status' => $k])) ?>"><?= $l ?></a>
    <?php endforeach; ?>
</nav>
<form class="filters" method="get" action="index.php">
    <input type="hidden" name="r" value="payments"><input type="hidden" name="status" value="<?= e($_GET['status'] ?? '') ?>">
    <label>Search<input name="q" value="<?= e($_GET['q'] ?? '') ?>" placeholder="Payer, reference or receipt"></label>
    <label>Method<select name="method"><option value="">Any</option><?php foreach (PaymentService::METHODS as $k => $l): ?><option value="<?= $k ?>"<?= selected($_GET['method'] ?? '', $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>From<input type="date" name="from" value="<?= e($_GET['from'] ?? '') ?>"></label>
    <label>To<input type="date" name="to" value="<?= e($_GET['to'] ?? '') ?>"></label>
    <button class="btn-ghost">Filter</button>
</form>
<div class="table-wrap"><table>
    <thead><tr><th>Date</th><th>Payer</th><th>Campaign</th><th>Reference</th><th>Method</th><th class="num">Amount</th><th>Status</th><th>Recorded / reviewed</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($payments as $p): ?>
        <tr>
            <td class="nowrap"><?= fmt_date($p['paid_on']) ?></td>
            <td><a href="<?= e($p['member_id'] ? url('members/show', ['id' => $p['member_id']]) : url('households/show', ['id' => $p['household_id']])) ?>"><?= e($p['payer']) ?></a></td>
            <td><?= e($p['campaign']) ?></td>
            <td class="nowrap"><?= e($p['reference_no']) ?><?php if ($p['receipt_no']): ?><br><small class="muted"><?= e($p['receipt_no']) ?></small><?php endif; ?></td>
            <td><?= e(PaymentService::METHODS[$p['method']]) ?></td>
            <td class="num"><?= e(money($p['amount'], false)) ?></td>
            <td><?= status_badge($p['status']) ?><?php if ($p['review_note']): ?><br><small class="muted"><?= e($p['review_note']) ?></small><?php endif; ?></td>
            <td><small><?= e($p['recorder']) ?><?= $p['reviewer'] ? '<br>' . e($p['reviewer']) : '' ?></small></td>
            <td class="actions">
                <?php if ($p['status'] === 'pending' && $auth->can('payments.review') && (int) $p['recorded_by'] !== (int) $user['id']): ?>
                    <form method="post" action="<?= e(url('payments/confirm')) ?>" data-confirm="Confirm payment <?= e($p['reference_no']) ?> of <?= e(money($p['amount'])) ?>? A receipt will be issued and the ledger updated."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="btn btn-ok btn-sm">Confirm</button></form>
                    <details class="inline"><summary class="btn btn-danger btn-sm">Reject</summary>
                        <form method="post" action="<?= e(url('payments/reject')) ?>" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                        <input name="note" required minlength="5" maxlength="255" placeholder="Reason" aria-label="Reason for rejection"><button class="btn btn-danger btn-sm">Reject</button></form></details>
                <?php elseif ($p['status'] === 'pending'): ?>
                    <small class="muted">Awaiting another officer</small>
                <?php endif; ?>
                <?php if (in_array($p['status'], ['confirmed', 'reversed'], true)): ?>
                    <a class="btn btn-ghost btn-sm" href="<?= e(url('payments/receipt', ['id' => $p['id']])) ?>">Receipt</a>
                <?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$payments): ?><tr><td colspan="9"><?= $view->partial('partials/empty', ['message' => 'No payments match.']) ?></td></tr><?php endif; ?>
    </tbody>
    <?php if ($payments): ?><tfoot><tr><td colspan="5">Total of all matching payments</td><td class="num"><?= e(money($total, false)) ?></td><td colspan="3"></td></tr></tfoot><?php endif; ?>
</table></div>
<?= $view->partial('partials/pagination', ['pager' => $pager]) ?>
