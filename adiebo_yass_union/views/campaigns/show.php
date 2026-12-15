<?php use Ayu\Core\Money; ?>
<div class="page-head">
    <div><h1><?= e($campaign['title']) ?></h1>
        <p><?= e(ucfirst($campaign['category'])) ?> · <?= e($campaign['fund']) ?> · <?= e(money($campaign['amount'])) ?> per <?= e($campaign['basis']) ?> · <?= status_badge($campaign['status']) ?></p></div>
    <div class="page-actions">
        <?php if ($auth->can('reports.view')): ?><a class="btn btn-ghost" href="<?= e(url('reports/view', ['type' => 'campaign', 'id' => $campaign['id']])) ?>">Printable list</a><?php endif; ?>
        <?php if ($auth->can('payments.record') && $campaign['status'] === 'active'): ?><a class="btn btn-gold" href="<?= e(url('payments/create', ['campaign_id' => $campaign['id']])) ?>">Record payment</a><?php endif; ?>
        <?php if ($auth->can('campaigns.manage')): ?>
            <?php if ($campaign['status'] === 'active'): ?>
                <form method="post" action="<?= e(url('campaigns/sync')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $campaign['id'] ?>"><button class="btn-ghost" title="Charge members or households added since the campaign started">Charge new payers</button></form>
                <form method="post" action="<?= e(url('campaigns/status')) ?>" data-confirm="Close this campaign? Payments can no longer be recorded until it is reopened."><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $campaign['id'] ?>"><input type="hidden" name="status" value="closed"><button class="btn-danger">Close</button></form>
            <?php else: ?>
                <form method="post" action="<?= e(url('campaigns/status')) ?>"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $campaign['id'] ?>"><input type="hidden" name="status" value="active"><button class="btn-ghost">Reopen</button></form>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<div class="stats">
    <div class="stat"><span>Assessed (open obligations)</span><strong><?= e(money(Money::toDecimal($totals['due']))) ?></strong></div>
    <div class="stat"><span>Collected</span><strong><?= e(money(Money::toDecimal($totals['paid']))) ?></strong><small><?= $totals['due'] ? round($totals['paid'] * 100 / $totals['due']) : 0 ?>% of assessed</small></div>
    <div class="stat"><span>Pending confirmation</span><strong><?= e(money(Money::toDecimal($totals['pending']))) ?></strong></div>
    <div class="stat alert"><span>Outstanding</span><strong><?= e(money(Money::toDecimal(max(0, $totals['due'] - $totals['paid'])))) ?></strong><small><?= $totals['settled'] ?> settled · <?= $totals['open'] ?> owing</small></div>
</div>
<section class="card">
    <h2>Payers</h2>
    <nav class="tabs">
        <?php foreach (['' => 'Everyone', 'unpaid' => 'Owing', 'paid' => 'Settled'] as $k => $l): ?>
            <a class="<?= (string) $filter === $k ? 'active' : '' ?>" href="<?= e(url('campaigns/show', ['id' => $campaign['id'], 'show' => $k])) ?>"><?= $l ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="table-wrap"><table>
        <thead><tr><th><?= $campaign['basis'] === 'household' ? 'Household' : 'Member' ?></th><th class="num">Due</th><th class="num">Paid</th><th class="num">Pending</th><th class="num">Balance</th><th>Status</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($rows as $r): ?>
            <tr>
                <td><a href="<?= e($r['member_id'] ? url('members/show', ['id' => $r['member_id']]) : url('households/show', ['id' => $r['household_id']])) ?>"><?= e($r['payer']) ?></a> <small class="muted"><?= e($r['membership_no'] ?? '') ?></small></td>
                <td class="num"><?= e(money($r['amount_due'], false)) ?></td>
                <td class="num"><?= e(money($r['paid'], false)) ?></td>
                <td class="num"><?= Money::toPesewas($r['pending']) ? e(money($r['pending'], false)) : '—' ?></td>
                <td class="num"><?= $r['status'] === 'waived' ? '—' : e(money(Money::toDecimal($r['balance']), false)) ?></td>
                <td><?= $r['status'] === 'waived' ? status_badge('waived') . ' <small class="muted">' . e($r['waived_reason']) . '</small>' : status_badge($r['balance'] ? 'open' : 'paid') ?></td>
                <td class="actions">
                    <?php if ($r['balance'] > 0 && $campaign['status'] === 'active' && $auth->can('payments.record')): ?>
                        <a class="btn btn-sm" href="<?= e(url('payments/create', ['obligation_id' => $r['id']])) ?>">Pay</a>
                    <?php endif; ?>
                    <?php if ($r['status'] === 'open' && !Money::toPesewas($r['paid']) && !Money::toPesewas($r['pending']) && $auth->can('obligations.waive')): ?>
                        <form method="post" action="<?= e(url('obligations/waive')) ?>" class="inline-form"><?= csrf_field() ?>
                            <input type="hidden" name="obligation_id" value="<?= (int) $r['id'] ?>">
                            <input name="reason" required minlength="5" maxlength="255" placeholder="Waiver reason" aria-label="Waiver reason">
                            <button class="btn btn-danger btn-sm">Waive</button></form>
                    <?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$rows): ?><tr><td colspan="7" class="muted">No payers in this view.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<section class="card">
    <h2>Campaign record</h2>
    <dl class="details">
        <dt>Created</dt><dd><?= fmt_datetime($campaign['created_at']) ?> by <?= e($campaign['creator']) ?></dd>
        <?php if ($campaign['period_month']): ?><dt>Savings month</dt><dd><?= e(date('F Y', strtotime($campaign['period_month'] . '-01'))) ?></dd><?php endif; ?>
        <dt>Due date</dt><dd><?= fmt_date($campaign['due_date']) ?></dd>
        <?php if ($campaign['welfare_title']): ?><dt>Welfare event</dt><dd><?= e($campaign['welfare_title']) ?></dd><?php endif; ?>
        <?php if ($campaign['closed_at']): ?><dt>Closed</dt><dd><?= fmt_datetime($campaign['closed_at']) ?></dd><?php endif; ?>
        <?php if ($campaign['notes']): ?><dt>Notes</dt><dd class="pre"><?= e($campaign['notes']) ?></dd><?php endif; ?>
    </dl>
</section>
