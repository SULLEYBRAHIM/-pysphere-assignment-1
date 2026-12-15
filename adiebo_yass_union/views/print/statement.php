<?php use Ayu\Core\Money; $due = $paid = 0; ?>
<div class="meta">
    <div><strong><?= e($member['full_name']) ?></strong><br><?= e($member['membership_no']) ?><?= $member['phone'] ? ' · ' . e($member['phone']) : '' ?></div>
    <div>Statement date: <?= e(date('d M Y')) ?></div>
</div>
<h3>Obligations</h3>
<table>
    <thead><tr><th>Campaign</th><th>Charged to</th><th class="num">Due</th><th class="num">Paid</th><th class="num">Balance</th></tr></thead>
    <tbody><?php foreach ($statement['obligations'] as $o): $b = $o['status'] === 'waived' ? 0 : max(0, Money::toPesewas($o['amount_due']) - Money::toPesewas($o['paid']));
        if ($o['status'] === 'open') { $due += Money::toPesewas($o['amount_due']); $paid += Money::toPesewas($o['paid']); } ?>
        <tr><td><?= e($o['title']) ?><?= $o['status'] === 'waived' ? ' (waived)' : '' ?></td><td><?= $o['household_id'] ? 'Household' : 'Member' ?></td>
            <td class="num"><?= e(money($o['amount_due'], false)) ?></td><td class="num"><?= e(money($o['paid'], false)) ?></td><td class="num"><?= e(money(Money::toDecimal($b), false)) ?></td></tr>
    <?php endforeach; ?></tbody>
    <tfoot><tr><td colspan="2">Totals</td><td class="num"><?= e(money(Money::toDecimal($due), false)) ?></td><td class="num"><?= e(money(Money::toDecimal($paid), false)) ?></td><td class="num"><?= e(money(Money::toDecimal(max(0, $due - $paid)), false)) ?></td></tr></tfoot>
</table>
<h3>Confirmed payments</h3>
<table>
    <thead><tr><th>Date</th><th>Receipt</th><th>Campaign</th><th>Method</th><th class="num">Amount</th></tr></thead>
    <tbody><?php foreach ($statement['payments'] as $p): if ($p['status'] !== 'confirmed') continue; ?>
        <tr><td><?= fmt_date($p['paid_on']) ?></td><td><?= e($p['receipt_no']) ?></td><td><?= e($p['title']) ?></td><td><?= e(strtoupper($p['method'])) ?></td><td class="num"><?= e(money($p['amount'], false)) ?></td></tr>
    <?php endforeach; ?></tbody>
</table>
<div class="amount-box"><span>Balance outstanding</span><span><?= e(money(Money::toDecimal(max(0, $due - $paid)))) ?></span></div>
<p class="note">Payments awaiting confirmation are not included. Contact the treasurer about any difference.</p>
