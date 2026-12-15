<?php use Ayu\Core\Money; use Ayu\Services\PaymentService; ?>
<div class="page-head"><div><h1>Record a payment</h1><p>The payment stays pending until another officer confirms it. Only then is a receipt issued.</p></div></div>
<section class="card">
<?php if (!$options): ?>
    <p class="muted">There are no open obligations to pay. Start a campaign first, or check that it is active.</p>
<?php else: ?>
<form method="post" action="<?= e(url('payments/store')) ?>">
    <?= csrf_field() ?>
    <div class="form-grid">
        <label class="full">Find payer<input type="search" data-filter-select="obligation_id" placeholder="Type a name, membership number or campaign to narrow the list"></label>
        <label class="full">Obligation being paid<select name="obligation_id" id="obligation_id" required size="8">
            <?php $sel = old('obligation_id', (string) $selected); foreach ($options as $o): $left = Money::toPesewas($o['amount_due']) - Money::toPesewas($o['taken']); ?>
                <option value="<?= (int) $o['id'] ?>"<?= selected($sel, $o['id']) ?>><?= e($o['payer']) ?><?= $o['membership_no'] ? ' · ' . e($o['membership_no']) : '' ?> — <?= e($o['title']) ?> — balance <?= e(money(Money::toDecimal($left))) ?></option>
            <?php endforeach; ?>
        </select><span class="hint">Balances already deduct payments waiting for confirmation.</span></label>
        <label>Amount (GH₵)<input name="amount" required inputmode="decimal" value="<?= e(old('amount')) ?>" placeholder="0.00"></label>
        <label>Method<select name="method" required><?php foreach (PaymentService::METHODS as $k => $l): ?><option value="<?= $k ?>"<?= selected(old('method', 'cash'), $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
        <label>Reference<input name="reference_no" required maxlength="100" value="<?= e(old('reference_no')) ?>"><span class="hint">MoMo transaction ID, bank slip number or cash book number. Must be unique.</span></label>
        <label>Date paid<input type="date" name="paid_on" required max="<?= date('Y-m-d') ?>" value="<?= e(old('paid_on', date('Y-m-d'))) ?>"></label>
        <label class="full">Notes<input name="notes" maxlength="255" value="<?= e(old('notes')) ?>"></label>
    </div>
    <div class="form-actions">
        <button type="submit" name="next" value="list">Save payment</button>
        <button type="submit" name="next" value="another" class="btn-ghost">Save and record another</button>
        <a class="btn btn-ghost" href="<?= e(url('payments')) ?>">Cancel</a>
    </div>
</form>
<?php endif; ?>
</section>
