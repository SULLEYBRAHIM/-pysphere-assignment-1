<div class="page-head"><div><h1>Settings</h1><p>Organisation details and contribution policy. Changes are recorded in the audit trail.</p></div></div>
<div class="split">
<section class="card" id="organisation">
    <h2>Organisation and policy</h2>
    <form method="post" action="<?= e(url('settings/update')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Organisation name<input name="org_name" required maxlength="120" value="<?= e($s->get('org_name')) ?>"></label>
            <label>Motto<input name="org_motto" maxlength="120" value="<?= e($s->get('org_motto')) ?>"></label>
            <label class="full">Address (printed on receipts)<input name="org_address" maxlength="255" value="<?= e($s->get('org_address')) ?>"></label>
            <label>Phone<input name="org_phone" value="<?= e($s->get('org_phone')) ?>"></label>
            <label>Email<input type="email" name="org_email" value="<?= e($s->get('org_email')) ?>"></label>
            <label>Receipt prefix<input name="receipt_prefix" required value="<?= e($s->get('receipt_prefix')) ?>"><span class="hint">Receipts read <?= e($s->get('receipt_prefix')) ?>-<?= date('Y') ?>-000123</span></label>
            <label>Membership number prefix<input name="membership_prefix" required value="<?= e($s->get('membership_prefix')) ?>"></label>
            <label>Project levy per household (GH₵)<input name="project_household_amount" required inputmode="decimal" value="<?= e($s->get('project_household_amount')) ?>"></label>
            <label>Wedding, naming, funeral per member (GH₵)<input name="welfare_member_amount" required inputmode="decimal" value="<?= e($s->get('welfare_member_amount')) ?>"></label>
            <label>Approvals needed per expense<select name="expense_approvals_required"><?php foreach (['1', '2', '3'] as $n): ?><option<?= selected($s->get('expense_approvals_required'), $n) ?>><?= $n ?></option><?php endforeach; ?></select></label>
        </div>
        <div class="form-actions"><button type="submit">Save settings</button></div>
    </form>
</section>
<aside>
<section class="card" id="rates">
    <h2>Monthly savings rate</h2>
    <p class="muted">Each monthly savings campaign charges the rate in effect for its month. A new rate cannot be back-dated over months that already have campaigns.</p>
    <form method="post" action="<?= e(url('settings/rates/store')) ?>" class="stack"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Amount per member (GH₵)<input name="amount" required inputmode="decimal"></label>
            <label>Effective from<input type="month" name="effective_month" required value="<?= date('Y-m', strtotime('first day of next month')) ?>"></label>
        </div>
        <label>Approval reference<input name="notes" maxlength="255" placeholder="e.g. AGM resolution 3, March 2027"></label>
        <button type="submit">Add rate</button>
    </form>
    <ul class="tasks"><?php foreach ($rates as $r): ?><li><span><?= e(money($r['amount'])) ?> from <?= e(date('F Y', strtotime($r['effective_from']))) ?><?= $r['notes'] ? '<br><small class="muted">' . e($r['notes']) . '</small>' : '' ?></span><small><?= e($r['full_name']) ?></small></li><?php endforeach; ?></ul>
    <?php if (!$rates): ?><p class="flash flash-warning">No rate set. Monthly savings campaigns cannot be created until one exists.</p><?php endif; ?>
</section>
<section class="card" id="funds">
    <h2>Funds and ledger accounts</h2>
    <ul class="tasks"><?php foreach ($funds as $f): ?><li><span><strong><?= e($f['name']) ?></strong><br><small class="muted">Receipts credit <?= e($f['credit_account_code'] . ' ' . $f['credit_name']) ?>; spending debits <?= e($f['expense_account_code'] . ' ' . $f['expense_name']) ?></small></span></li><?php endforeach; ?></ul>
</section>
</aside>
</div>
