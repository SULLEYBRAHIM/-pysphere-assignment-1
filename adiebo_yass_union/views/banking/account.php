<?php use Ayu\Core\Money; $a = $rec['account']; ?>
<div class="page-head">
    <div><h1><?= e($a['label']) ?></h1><p><?= e($a['institution']) ?><?= $a['account_last4'] ? ' · ending ' . e($a['account_last4']) : '' ?></p></div>
    <div class="page-actions"><a class="btn btn-ghost" href="<?= e(url('banking')) ?>">All accounts</a></div>
</div>
<div class="stats">
    <div class="stat"><span>Statement balance</span><strong><?= e(money(Money::toDecimal($rec['statement_balance']))) ?></strong><small>Opening balance plus all lines entered</small></div>
    <div class="stat"><span>Ledger balance (<?= $a['ledger_account_code'] === '1100' ? 'all MoMo' : 'all bank' ?>)</span><strong><?= e(money(Money::toDecimal($rec['ledger_balance']))) ?></strong><small>From confirmed receipts and paid expenses</small></div>
    <div class="stat alert"><span>Unmatched lines</span><strong><?= $rec['unmatched_lines'] ?></strong><small>of <?= $rec['lines'] ?> statement lines</small></div>
    <div class="stat"><span>Recorded, not yet on statement</span><strong><?= e(money(Money::toDecimal($rec['unbanked_payments'] - $rec['unbanked_expenses']))) ?></strong><small>Net receipts less payments</small></div>
</div>
<section class="card">
    <h2>Statement lines</h2>
    <nav class="tabs">
        <a class="<?= $show === 'unmatched' ? 'active' : '' ?>" href="<?= e(url('banking/account', ['id' => $a['id']])) ?>">Unmatched</a>
        <a class="<?= $show === 'all' ? 'active' : '' ?>" href="<?= e(url('banking/account', ['id' => $a['id'], 'show' => 'all'])) ?>">All lines</a>
    </nav>
    <div class="table-wrap"><table>
        <thead><tr><th>Date</th><th>Reference</th><th>Description</th><th class="num">In</th><th class="num">Out</th><th>Matched to</th></tr></thead>
        <tbody>
        <?php foreach ($lines as $l): $amt = Money::toPesewas($l['amount']); ?>
            <tr>
                <td class="nowrap"><?= fmt_date($l['txn_date']) ?></td><td><?= e($l['reference_no']) ?></td><td><?= e($l['description'] ?? '') ?></td>
                <td class="num"><?= $l['direction'] === 'credit' ? e(money($l['amount'], false)) : '' ?></td>
                <td class="num"><?= $l['direction'] === 'debit' ? e(money($l['amount'], false)) : '' ?></td>
                <td>
                <?php if ($l['payment_id'] || $l['expense_id']): ?>
                    <?= $l['payment_id'] ? 'Receipt ' . e($l['receipt_no'] ?? $l['payment_ref']) : 'Expense: ' . e($l['expense_payee']) ?>
                    <?php if ($auth->can('banking.manage')): ?><form method="post" action="<?= e(url('banking/unmatch')) ?>" class="inline-form" data-confirm="Remove this match?"><?= csrf_field() ?><input type="hidden" name="bank_transaction_id" value="<?= (int) $l['id'] ?>"><button class="btn btn-ghost btn-sm">Unmatch</button></form><?php endif; ?>
                <?php elseif ($auth->can('banking.manage')):
                    $cands = $l['direction'] === 'credit'
                        ? array_filter($openPayments, fn ($p) => Money::toPesewas($p['amount']) === $amt)
                        : array_filter($openExpenses, fn ($x) => Money::toPesewas($x['amount']) === $amt); ?>
                    <?php if ($cands): ?>
                    <form method="post" action="<?= e(url('banking/match')) ?>" class="inline-form"><?= csrf_field() ?>
                        <input type="hidden" name="bank_transaction_id" value="<?= (int) $l['id'] ?>">
                        <select name="target" aria-label="Record to match"><?php foreach ($cands as $c): ?>
                            <?php if ($l['direction'] === 'credit'): ?><option value="p:<?= (int) $c['id'] ?>"><?= e($c['reference_no'] . ' · ' . $c['payer'] . ' · ' . date('d M', strtotime($c['paid_on']))) ?></option>
                            <?php else: ?><option value="e:<?= (int) $c['id'] ?>"><?= e($c['paid_reference'] . ' · ' . $c['payee'] . ' · ' . date('d M', strtotime($c['paid_on']))) ?></option><?php endif; ?>
                        <?php endforeach; ?></select>
                        <button class="btn btn-sm">Match</button>
                    </form>
                    <?php else: ?><span class="muted">No record of the same amount</span><?php endif; ?>
                <?php else: ?><?= status_badge('unmatched') ?><?php endif; ?>
                </td>
            </tr>
        <?php endforeach; ?>
        <?php if (!$lines): ?><tr><td colspan="6" class="muted">No lines in this view.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
</section>
<?php if ($auth->can('banking.manage')): ?>
<div class="grid grid-2">
    <section class="card">
        <h2>Add a statement line</h2>
        <form method="post" action="<?= e(url('banking/transactions/store')) ?>"><?= csrf_field() ?>
            <input type="hidden" name="bank_account_id" value="<?= (int) $a['id'] ?>">
            <div class="form-grid">
                <label>Date<input type="date" name="txn_date" required value="<?= e(old('txn_date', date('Y-m-d'))) ?>"></label>
                <label>Direction<select name="direction"><option value="credit">Money in</option><option value="debit"<?= selected(old('direction'), 'debit') ?>>Money out</option></select></label>
                <label>Amount (GH₵)<input name="amount" required inputmode="decimal" value="<?= e(old('amount')) ?>"></label>
                <label>Statement reference<input name="reference_no" required maxlength="100" value="<?= e(old('reference_no')) ?>"></label>
                <label class="full">Description<input name="description" maxlength="255" value="<?= e(old('description')) ?>"></label>
            </div>
            <div class="form-actions"><button type="submit">Add line</button></div>
        </form>
    </section>
    <section class="card">
        <h2>Import a statement (CSV)</h2>
        <p class="muted">Four columns in this order: date, reference, description, amount. Positive amounts are money in, negative amounts money out. A heading row is skipped. Lines whose reference is already on file are skipped, so re-importing is safe.</p>
        <form method="post" action="<?= e(url('banking/import')) ?>" enctype="multipart/form-data" class="stack"><?= csrf_field() ?>
            <input type="hidden" name="bank_account_id" value="<?= (int) $a['id'] ?>">
            <label>CSV file<input type="file" name="statement" accept=".csv,text/csv" required></label>
            <button type="submit">Import</button>
        </form>
    </section>
</div>
<?php endif; ?>
