<?php use Ayu\Core\Money; $due = $paid = 0;
foreach ($statement['obligations'] as $o) { if ($o['status'] === 'open') { $due += Money::toPesewas($o['amount_due']); $paid += Money::toPesewas($o['paid']); } } ?>
<div class="page-head"><div><h1>Welcome, <?= e($member['full_name']) ?></h1><p><?= e($member['membership_no']) ?><?= $member['household'] ? ' · ' . e($member['household']) : '' ?></p></div></div>
<div class="stats">
    <div class="stat"><span>Total charged</span><strong><?= e(money(Money::toDecimal($due))) ?></strong></div>
    <div class="stat"><span>Paid</span><strong><?= e(money(Money::toDecimal($paid))) ?></strong></div>
    <div class="stat alert"><span>Balance owing</span><strong><?= e(money(Money::toDecimal(max(0, $due - $paid)))) ?></strong></div>
</div>
<div class="split">
<div>
    <section class="card"><h2>My contributions</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Campaign</th><th class="num">Due</th><th class="num">Paid</th><th class="num">Balance</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($statement['obligations'] as $o): $b = $o['status'] === 'waived' ? 0 : max(0, Money::toPesewas($o['amount_due']) - Money::toPesewas($o['paid'])); ?>
                <tr><td><?= e($o['title']) ?><?= $o['household_id'] ? ' <small class="muted">(household)</small>' : '' ?></td><td class="num"><?= e(money($o['amount_due'], false)) ?></td><td class="num"><?= e(money($o['paid'], false)) ?></td>
                <td class="num"><?= e(money(Money::toDecimal($b), false)) ?></td><td><?= $o['status'] === 'waived' ? status_badge('waived') : status_badge($b ? 'open' : 'paid') ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$statement['obligations']): ?><tr><td colspan="5" class="muted">Nothing charged yet.</td></tr><?php endif; ?></tbody>
        </table></div></section>
    <section class="card"><h2>My receipts</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Receipt</th><th>For</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody><?php foreach ($statement['payments'] as $p): ?>
                <tr><td class="nowrap"><?= fmt_date($p['paid_on']) ?></td><td class="nowrap"><?= $p['receipt_no'] ? '<a href="' . e(url('portal/receipt', ['id' => $p['id']])) . '">' . e($p['receipt_no']) . '</a>' : '—' ?></td>
                <td><?= e($p['title']) ?></td><td class="num"><?= e(money($p['amount'], false)) ?></td><td><?= status_badge($p['status']) ?></td></tr>
            <?php endforeach; ?>
            <?php if (!$statement['payments']): ?><tr><td colspan="5" class="muted">No payments yet.</td></tr><?php endif; ?></tbody>
        </table></div></section>
</div>
<aside>
    <section class="card"><h2>Upcoming meetings</h2>
        <ul class="tasks"><?php foreach ($meetings as $m): ?><li><?= e($m['title']) ?><small><?= fmt_datetime($m['meeting_at']) ?></small></li><?php endforeach; ?></ul>
        <?php if (!$meetings): ?><p class="muted">None scheduled.</p><?php endif; ?></section>
    <section class="card"><h2>Announcements</h2>
        <?php foreach ($news as $n): ?><h3><?= e($n['title']) ?></h3><p class="pre"><?= e($n['body']) ?></p><?php endforeach; ?>
        <?php if (!$news): ?><p class="muted">No announcements.</p><?php endif; ?></section>
</aside>
</div>
