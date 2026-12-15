<?php use Ayu\Core\Money; ?>
<div class="page-head">
    <div><h1><?= e($member['full_name']) ?></h1><p><?= e($member['membership_no']) ?> · <?= status_badge($member['status']) ?></p></div>
    <div class="page-actions">
        <?php if ($auth->can('reports.view')): ?><a class="btn btn-ghost" href="<?= e(url('reports/view', ['type' => 'statement', 'member_id' => $member['id']])) ?>">Printable statement</a><?php endif; ?>
        <?php if ($auth->can('members.manage')): ?><a class="btn" href="<?= e(url('members/edit', ['id' => $member['id']])) ?>">Edit</a><?php endif; ?>
    </div>
</div>
<div class="split">
<div>
<?php if ($statement !== null):
    $due = $paid = 0;
    foreach ($statement['obligations'] as $o) { if ($o['status'] === 'open') { $due += Money::toPesewas($o['amount_due']); $paid += Money::toPesewas($o['paid']); } } ?>
    <div class="stats">
        <div class="stat"><span>Total assessed</span><strong><?= e(money(Money::toDecimal($due))) ?></strong></div>
        <div class="stat"><span>Paid (confirmed)</span><strong><?= e(money(Money::toDecimal($paid))) ?></strong></div>
        <div class="stat alert"><span>Outstanding</span><strong><?= e(money(Money::toDecimal(max(0, $due - $paid)))) ?></strong></div>
    </div>
    <section class="card">
        <h2>Obligations</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Campaign</th><th>Charged to</th><th class="num">Due</th><th class="num">Paid</th><th class="num">Pending</th><th class="num">Balance</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($statement['obligations'] as $o): $bal = Money::toPesewas($o['amount_due']) - Money::toPesewas($o['paid']); ?>
                <tr>
                    <td><?= e($o['title']) ?></td>
                    <td><?= $o['household_id'] ? 'Household' : 'Member' ?></td>
                    <td class="num"><?= e(money($o['amount_due'], false)) ?></td>
                    <td class="num"><?= e(money($o['paid'], false)) ?></td>
                    <td class="num"><?= Money::toPesewas($o['pending']) ? e(money($o['pending'], false)) : '—' ?></td>
                    <td class="num"><?= $o['status'] === 'waived' ? '—' : e(money(Money::toDecimal(max(0, $bal)), false)) ?></td>
                    <td><?= $o['status'] === 'waived' ? status_badge('waived') : ($bal <= 0 ? status_badge('paid') : status_badge('open')) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$statement['obligations']): ?><tr><td colspan="7" class="muted">No obligations yet.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
    <section class="card">
        <h2>Payments</h2>
        <div class="table-wrap"><table>
            <thead><tr><th>Date</th><th>Campaign</th><th>Reference</th><th>Receipt</th><th>Method</th><th class="num">Amount</th><th>Status</th></tr></thead>
            <tbody>
            <?php foreach ($statement['payments'] as $p): ?>
                <tr>
                    <td class="nowrap"><?= fmt_date($p['paid_on']) ?></td><td><?= e($p['title']) ?></td><td class="nowrap"><?= e($p['reference_no']) ?></td>
                    <td class="nowrap"><?= $p['receipt_no'] ? '<a href="' . e(url('payments/receipt', ['id' => $p['id']])) . '">' . e($p['receipt_no']) . '</a>' : '—' ?></td>
                    <td><?= e(Ayu\Services\PaymentService::METHODS[$p['method']]) ?></td>
                    <td class="num"><?= e(money($p['amount'], false)) ?></td><td><?= status_badge($p['status']) ?></td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$statement['payments']): ?><tr><td colspan="7" class="muted">No payments recorded.</td></tr><?php endif; ?>
            </tbody>
        </table></div>
    </section>
<?php endif; ?>
</div>
<aside>
    <section class="card">
        <h2>Details</h2>
        <dl class="details">
            <dt>Phone</dt><dd><?= e($member['phone'] ?? '—') ?></dd>
            <dt>Email</dt><dd><?= e($member['email'] ?? '—') ?></dd>
            <dt>Gender</dt><dd><?= e($member['gender'] ? ucfirst($member['gender']) : '—') ?></dd>
            <dt>Date of birth</dt><dd><?= fmt_date($member['date_of_birth']) ?></dd>
            <dt>Occupation</dt><dd><?= e($member['occupation'] ?? '—') ?></dd>
            <dt>Address</dt><dd><?= e($member['address'] ?? '—') ?></dd>
            <dt>Family branch</dt><dd><?= e($member['family_branch'] ?? '—') ?></dd>
            <dt>Household</dt><dd><?= $member['household_id'] ? '<a href="' . e(url('households/show', ['id' => $member['household_id']])) . '">' . e($member['household']) . '</a> (' . e($member['relationship']) . ')' : '—' ?></dd>
            <dt>Joined</dt><dd><?= fmt_date($member['joined_on']) ?></dd>
            <dt>Eligible</dt><dd><?= $member['contribution_eligible'] ? 'Yes, charged in new campaigns' : 'No' ?></dd>
            <dt>Attendance</dt><dd><?= (int) $attendance['total'] ? (int) $attendance['present'] . ' of ' . (int) $attendance['total'] . ' meetings' : 'No records' ?></dd>
            <dt>Portal account</dt><dd><?= $account ? e($account['username']) . ($account['active'] ? '' : ' (inactive)') : 'None' ?></dd>
        </dl>
        <?php if ($member['notes']): ?><p class="pre muted"><?= e($member['notes']) ?></p><?php endif; ?>
    </section>
    <?php if ($offices): ?>
    <section class="card"><h2>Offices held</h2><ul class="tasks"><?php foreach ($offices as $o): ?><li><?= e($o['office']) ?><small><?= fmt_date($o['starts_on']) ?> – <?= $o['ends_on'] ? fmt_date($o['ends_on']) : 'present' ?></small></li><?php endforeach; ?></ul></section>
    <?php endif; ?>
</aside>
</div>
