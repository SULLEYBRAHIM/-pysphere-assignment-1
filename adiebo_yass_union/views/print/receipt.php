<?php use Ayu\Services\PaymentService; $p = $payment; ?>
<div class="meta">
    <div><strong>Receipt no.</strong> <?= e($p['receipt_no']) ?></div>
    <div><strong>Date paid</strong> <?= fmt_date($p['paid_on']) ?></div>
</div>
<?php if ($p['status'] === 'reversed'): ?><p class="stamp void">REVERSED — NOT VALID</p><?php else: ?><p class="stamp">CONFIRMED</p><?php endif; ?>
<dl class="receipt">
    <dt>Received from</dt><dd><?= e($p['payer']) ?><?= $p['membership_no'] ? ' (' . e($p['membership_no']) . ')' : '' ?><?= $p['household'] ? ' — household' : '' ?></dd>
    <dt>Being payment for</dt><dd><?= e($p['campaign']) ?></dd>
    <dt>Payment method</dt><dd><?= e(PaymentService::METHODS[$p['method']]) ?></dd>
    <dt>Payment reference</dt><dd><?= e($p['reference_no']) ?></dd>
    <dt>Recorded by</dt><dd><?= e($p['recorder']) ?></dd>
    <dt>Confirmed by</dt><dd><?= e($p['reviewer']) ?> on <?= fmt_datetime($p['reviewed_at']) ?></dd>
</dl>
<div class="amount-box"><span>Amount received</span><span><?= e(money($p['amount'])) ?></span></div>
<p class="words"><?= e(amount_in_words($p['amount'])) ?></p>
<div class="signatures"><div>Treasurer / receiving officer</div><div>Authorised reviewer</div></div>
<p class="note">This receipt was issued after independent confirmation in the union's management system. Verify receipts with the treasurer by quoting the receipt number.</p>
