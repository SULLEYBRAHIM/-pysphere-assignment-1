<?php $x = $expense; ?>
<div class="meta"><div><strong>Voucher</strong> <?= e($x['paid_reference']) ?></div><div><strong>Date</strong> <?= fmt_date($x['paid_on']) ?></div></div>
<dl class="receipt">
    <dt>Pay to</dt><dd><?= e($x['payee']) ?></dd>
    <dt>Purpose</dt><dd><?= e($x['description']) ?></dd>
    <dt>Fund</dt><dd><?= e($x['fund']) ?></dd>
    <dt>Method</dt><dd><?= e(Ayu\Services\PaymentService::METHODS[$x['paid_method']]) ?></dd>
    <dt>Requested by</dt><dd><?= e($x['requester']) ?>, <?= fmt_date($x['requested_at']) ?></dd>
    <dt>Approved by</dt><dd><?= e(implode(', ', array_map(fn ($d) => $d['full_name'] . ' (' . date('d M Y', strtotime($d['created_at'])) . ')', $decisions))) ?></dd>
    <dt>Paid by</dt><dd><?= e($x['payer_officer']) ?></dd>
    <dt>Expense no.</dt><dd>#<?= (int) $x['id'] ?> · ledger entry #<?= (int) $x['journal_entry_id'] ?></dd>
</dl>
<div class="amount-box"><span>Amount paid</span><span><?= e(money($x['amount'])) ?></span></div>
<p class="words"><?= e(amount_in_words($x['amount'])) ?></p>
<div class="signatures"><div>Received by (payee)</div><div>Treasurer</div><div>Approving officer</div></div>
