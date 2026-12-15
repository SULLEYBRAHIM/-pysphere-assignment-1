<?php use Ayu\Core\Money; ?>
<div class="page-head"><div><h1>Banking and mobile money</h1><p>Enter or import statement lines, then match each one to a confirmed payment or paid expense. Unmatched lines and unbanked records show where the books and the statement disagree.</p></div></div>
<?php if (!$accounts): ?><div class="card"><?= $view->partial('partials/empty', ['message' => 'No accounts yet. Add the union bank account or MoMo wallet below.']) ?></div><?php endif; ?>
<div class="grid grid-2">
<?php foreach ($accounts as $r): $a = $r['account']; ?>
    <section class="card">
        <h2><a href="<?= e(url('banking/account', ['id' => $a['id']])) ?>"><?= e($a['label']) ?></a></h2>
        <p class="muted"><?= e($a['institution']) ?><?= $a['account_last4'] ? ' · ending ' . e($a['account_last4']) : '' ?> · <?= $a['ledger_account_code'] === '1100' ? 'Mobile money' : 'Bank' ?></p>
        <dl class="details">
            <dt>Statement balance</dt><dd><?= e(money(Money::toDecimal($r['statement_balance']))) ?></dd>
            <dt>Unmatched statement lines</dt><dd><?= $r['unmatched_lines'] ?> of <?= $r['lines'] ?> (credits <?= e(money(Money::toDecimal($r['unmatched_credits']))) ?>, debits <?= e(money(Money::toDecimal($r['unmatched_debits']))) ?>)</dd>
            <dt>Recorded but not on statement</dt><dd>Receipts <?= e(money(Money::toDecimal($r['unbanked_payments']))) ?>, payments <?= e(money(Money::toDecimal($r['unbanked_expenses']))) ?></dd>
        </dl>
        <p><a class="btn btn-sm" href="<?= e(url('banking/account', ['id' => $a['id']])) ?>">Open and reconcile</a></p>
    </section>
<?php endforeach; ?>
</div>
<?php if ($auth->can('banking.manage')): ?>
<section class="card narrow" id="new">
    <h2>Add an account</h2>
    <form method="post" action="<?= e(url('banking/accounts/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Label<input name="label" required maxlength="120" placeholder="Union current account" value="<?= e(old('label')) ?>"></label>
            <label>Bank or network<input name="institution" required maxlength="120" value="<?= e(old('institution')) ?>"></label>
            <label>Type<select name="ledger_account_code"><option value="1200">Bank account</option><option value="1100"<?= selected(old('ledger_account_code'), '1100') ?>>Mobile money wallet</option></select></label>
            <label>Last four digits<input name="account_last4" pattern="\d{4}" maxlength="4" value="<?= e(old('account_last4')) ?>"></label>
            <label>Opening statement balance (GH₵)<input name="opening_balance" inputmode="decimal" value="<?= e(old('opening_balance', '0.00')) ?>"></label>
        </div>
        <div class="form-actions"><button type="submit">Add account</button></div>
    </form>
</section>
<?php endif; ?>
