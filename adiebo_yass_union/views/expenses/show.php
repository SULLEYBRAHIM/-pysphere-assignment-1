<?php $x = $expense; $mine = (int) $x['requested_by'] === (int) $user['id']; ?>
<div class="page-head">
    <div><h1>Expense #<?= (int) $x['id'] ?>: <?= e($x['payee']) ?></h1><p><?= e($x['fund']) ?> · <?= e(money($x['amount'])) ?> · <?= status_badge($x['status']) ?></p></div>
    <div class="page-actions">
        <?php if ($x['status'] === 'paid'): ?><a class="btn btn-ghost" href="<?= e(url('expenses/voucher', ['id' => $x['id']])) ?>">Payment voucher</a><?php endif; ?>
        <a class="btn btn-ghost" href="<?= e(url('expenses')) ?>">All expenses</a>
    </div>
</div>
<div class="split">
<div>
    <section class="card">
        <h2>Request</h2>
        <dl class="details">
            <dt>Purpose</dt><dd class="pre"><?= e($x['description']) ?></dd>
            <dt>Requested by</dt><dd><?= e($x['requester']) ?>, <?= fmt_datetime($x['requested_at']) ?></dd>
            <?php if ($x['welfare_title']): ?><dt>Welfare event</dt><dd><?= e($x['welfare_title']) ?></dd><?php endif; ?>
            <?php if ($x['status'] === 'paid'): ?>
                <dt>Paid</dt><dd><?= fmt_date($x['paid_on']) ?> by <?= e($x['payer_officer']) ?> (<?= e($methods[$x['paid_method']]) ?>, ref. <?= e($x['paid_reference']) ?>)</dd>
                <dt>Ledger entry</dt><dd><?php if ($auth->can('ledger.view')): ?><a href="<?= e(url('ledger/entry', ['id' => $x['journal_entry_id']])) ?>">#<?= (int) $x['journal_entry_id'] ?></a><?php else: ?>#<?= (int) $x['journal_entry_id'] ?><?php endif; ?></dd>
            <?php endif; ?>
        </dl>
    </section>
    <section class="card">
        <h2>Decisions (<?= count(array_filter($decisions, fn ($d) => $d['decision'] === 'approved')) ?> of <?= $required ?> approvals)</h2>
        <?php if (!$decisions): ?><p class="muted">No decisions yet.</p><?php endif; ?>
        <ul class="tasks"><?php foreach ($decisions as $d): ?>
            <li><span><?= e($d['full_name']) ?> <?= status_badge($d['decision']) ?><?= $d['note'] ? '<br><small class="muted">' . e($d['note']) . '</small>' : '' ?></span><small><?= fmt_datetime($d['created_at']) ?></small></li>
        <?php endforeach; ?></ul>
    </section>
</div>
<aside>
    <?php if ($x['status'] === 'pending' && $auth->can('expenses.approve')): ?>
    <section class="card">
        <h2>Your decision</h2>
        <?php if ($mine): ?><p class="muted">You requested this expense, so you cannot decide on it.</p>
        <?php elseif ($iDecided): ?><p class="muted">You have already recorded your decision.</p>
        <?php else: ?>
        <form method="post" action="<?= e(url('expenses/decide')) ?>" class="stack"><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
            <label>Note<textarea name="note" maxlength="255" placeholder="Required when rejecting"></textarea></label>
            <div class="form-actions"><button class="btn-ok" name="decision" value="approved">Approve</button><button class="btn-danger" name="decision" value="rejected">Reject</button></div>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if ($x['status'] === 'approved' && $auth->can('expenses.pay')): ?>
    <section class="card">
        <h2>Disburse</h2>
        <?php if ($iApproved): ?><p class="muted">You approved this expense, so another officer must pay it out.</p><?php else: ?>
        <form method="post" action="<?= e(url('expenses/pay')) ?>" class="stack" data-confirm="Record payment of <?= e(money($x['amount'])) ?> to <?= e($x['payee']) ?>? This posts to the ledger."><?= csrf_field() ?>
            <input type="hidden" name="id" value="<?= (int) $x['id'] ?>">
            <label>Paid from<select name="method"><?php foreach ($methods as $k => $l): ?><option value="<?= $k ?>"><?= $l ?></option><?php endforeach; ?></select></label>
            <label>Voucher / transfer reference<input name="reference" required maxlength="100"></label>
            <label>Date paid<input type="date" name="paid_on" required max="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d') ?>"></label>
            <button type="submit">Record disbursement</button>
        </form>
        <?php endif; ?>
    </section>
    <?php endif; ?>
    <?php if (in_array($x['status'], ['pending', 'approved'], true) && ($mine || $user['role'] === 'admin') && $auth->can('expenses.request')): ?>
    <form method="post" action="<?= e(url('expenses/cancel')) ?>" data-confirm="Cancel this request?"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $x['id'] ?>"><button class="btn-danger">Cancel request</button></form>
    <?php endif; ?>
</aside>
</div>
