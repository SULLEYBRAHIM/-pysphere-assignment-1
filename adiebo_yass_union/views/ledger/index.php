<?php use Ayu\Core\Money; $td = $tc = 0; ?>
<div class="page-head">
    <div><h1>General ledger</h1><p>Double-entry records posted automatically by confirmed payments, approved reversals and paid expenses. Entries cannot be edited; mistakes are corrected by reversal.</p></div>
    <div class="page-actions"><a class="btn btn-ghost" href="<?= e(url('reports/view', ['type' => 'trial', 'from' => $from, 'to' => $to])) ?>">Printable trial balance</a></div>
</div>
<form class="filters" method="get" action="index.php"><input type="hidden" name="r" value="ledger">
    <label>From<input type="date" name="from" value="<?= e($from ?? '') ?>"></label>
    <label>To<input type="date" name="to" value="<?= e($to ?? '') ?>"></label>
    <label>Account<select name="account"><option value="">All accounts</option><?php foreach ($accounts as $c => $n): ?><option value="<?= e($c) ?>"<?= selected($account, $c) ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
    <button class="btn-ghost">Apply</button>
</form>
<div class="split">
<section class="card">
    <h2>Journal</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>#</th><th>Date</th><th>Memo</th><th>Source</th><th class="num">Amount</th><th>By</th></tr></thead>
        <tbody>
        <?php foreach ($entries as $je): ?>
            <tr><td><a href="<?= e(url('ledger/entry', ['id' => $je['id']])) ?>"><?= (int) $je['id'] ?></a></td><td class="nowrap"><?= fmt_date($je['entry_date']) ?></td>
                <td><?= e($je['memo']) ?></td><td><?= e($je['source_type']) ?> <?= $je['source_id'] ? '#' . (int) $je['source_id'] : '' ?></td>
                <td class="num"><?= e(money($je['total'], false)) ?></td><td><small><?= e($je['full_name']) ?></small></td></tr>
        <?php endforeach; ?>
        <?php if (!$entries): ?><tr><td colspan="6" class="muted">No entries.</td></tr><?php endif; ?>
        </tbody>
    </table></div>
    <?= $view->partial('partials/pagination', ['pager' => $pager]) ?>
</section>
<section class="card">
    <h2>Trial balance</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Account</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
        <tbody>
        <?php foreach ($trial as $t): if (!$t['balance']) continue; $d = max(0, $t['balance']); $c = max(0, -$t['balance']); $td += $d; $tc += $c; ?>
            <tr><td><a href="<?= e(url('ledger', ['account' => $t['code'], 'from' => $from, 'to' => $to])) ?>"><?= e($t['code']) ?></a> <?= e($t['name']) ?></td>
                <td class="num"><?= $d ? e(money(Money::toDecimal($d), false)) : '' ?></td><td class="num"><?= $c ? e(money(Money::toDecimal($c), false)) : '' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot><tr><td>Totals <?= $td === $tc ? status_badge('balanced') : status_badge('unbalanced') ?></td><td class="num"><?= e(money(Money::toDecimal($td), false)) ?></td><td class="num"><?= e(money(Money::toDecimal($tc), false)) ?></td></tr></tfoot>
    </table></div>
</section>
</div>
