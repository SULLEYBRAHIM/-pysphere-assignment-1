<div class="page-head"><div><h1>Payment reversals</h1><p>A confirmed payment is never deleted. A reversal, requested by one officer and approved by another, posts an offsetting ledger entry and voids the receipt.</p></div></div>
<?php if ($auth->can('reversals.request')): ?>
<details class="panel" id="new"<?= old('payment_id') !== '' ? ' open' : '' ?>>
    <summary>Request a reversal</summary>
    <div>
    <?php if (!$eligible): ?><p class="muted">No confirmed payments are eligible. Payments matched to a bank line must be unmatched first.</p><?php else: ?>
    <form method="post" action="<?= e(url('reversals/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label class="full">Confirmed payment<select name="payment_id" required><?php foreach ($eligible as $id => $label): ?><option value="<?= $id ?>"<?= selected(old('payment_id'), $id) ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
            <label class="full">Reason<textarea name="reason" required minlength="10" placeholder="For example: recorded twice; the member's MoMo transfer was reversed by the network"><?= e(old('reason')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Submit request</button></div>
    </form>
    <?php endif; ?>
    </div>
</details>
<?php endif; ?>
<div class="table-wrap"><table>
    <thead><tr><th>Requested</th><th>Payment</th><th>Payer</th><th class="num">Amount</th><th>Reason</th><th>Status</th><th>Review</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($requests as $r): ?>
        <tr>
            <td class="nowrap"><?= fmt_date($r['requested_at']) ?><br><small class="muted"><?= e($r['requester']) ?></small></td>
            <td class="nowrap"><a href="<?= e(url('payments/receipt', ['id' => $r['payment_id']])) ?>"><?= e($r['receipt_no'] ?? $r['reference_no']) ?></a></td>
            <td><?= e($r['payer']) ?></td>
            <td class="num"><?= e(money($r['amount'], false)) ?></td>
            <td><?= e($r['reason']) ?></td>
            <td><?= status_badge($r['status']) ?></td>
            <td><small><?= $r['reviewer'] ? e($r['reviewer']) . ', ' . fmt_date($r['reviewed_at']) : '—' ?><?= $r['review_note'] ? '<br>' . e($r['review_note']) : '' ?></small></td>
            <td class="actions">
            <?php if ($r['status'] === 'pending' && $auth->can('reversals.review') && (int) $r['requested_by'] !== (int) $user['id']): ?>
                <form method="post" action="<?= e(url('reversals/review')) ?>" class="inline-form" data-confirm="Record this decision? An approval posts a reversing ledger entry and cannot be undone."><?= csrf_field() ?>
                    <input type="hidden" name="id" value="<?= (int) $r['id'] ?>">
                    <input name="note" maxlength="255" placeholder="Note (optional)" aria-label="Review note">
                    <button class="btn btn-ok btn-sm" name="decision" value="approved">Approve</button>
                    <button class="btn btn-danger btn-sm" name="decision" value="rejected">Reject</button>
                </form>
            <?php elseif ($r['status'] === 'pending'): ?><small class="muted">Awaiting another officer</small><?php endif; ?>
            </td>
        </tr>
    <?php endforeach; ?>
    <?php if (!$requests): ?><tr><td colspan="8"><?= $view->partial('partials/empty', ['message' => 'No reversal requests.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
