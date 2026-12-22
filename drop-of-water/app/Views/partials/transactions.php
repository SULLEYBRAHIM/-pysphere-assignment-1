<?php /** @var array $rows  @var bool $member show the member column  @var bool $staff link to the staff page */ ?>
<div class="table"><table class="stack-table"><thead><tr><?php if ($member): ?><th>Member</th><?php endif ?><th>Transaction</th><th>Type</th><th>Covers</th><th>Status</th><th class="r">Amount</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $t): ?><tr>
  <?php if ($member): ?><td><a class="strong" href="<?= url('/members/' . $t['member_id']) ?>"><?= e($t['member_name']) ?></a><br><small class="nowrap"><?= e($t['member_no']) ?></small></td><?php endif ?>
  <td class="nowrap"><?php if ($staff): ?><a href="<?= url('/transactions/' . $t['id']) ?>"><?= e($t['reference']) ?></a><?php else: ?><?= e($t['reference']) ?><?php endif ?><br><small><?= fdatetime($t['transaction_date']) ?></small></td>
  <td class="nowrap"><?= e(ucfirst($t['type'])) ?><?= $t['method_name'] ? '<br><small>' . e($t['method_name']) . '</small>' : '' ?></td>
  <td class="nowrap"><?php if ($t['type'] === 'contribution' && $t['status'] !== 'pending' && $t['status'] !== 'rejected'): ?><?= $t['days_covered'] ? plural((int) $t['days_covered'], 'day') . '<br><small>' . fdate($t['coverage_start'], 'j M') . ' to ' . fdate($t['coverage_end'], 'j M') . '</small>' : '<small>Held as credit</small>' ?><?php endif ?></td>
  <td><?= badge($t['status']) ?></td><td class="r strong"><?= money($t['amount']) ?></td>
  <td class="r"><?php if ($t['receipt_id']): ?><a class="btn small" href="<?= url('/receipts/' . $t['receipt_id']) ?>">Receipt</a><?php endif ?></td>
</tr><?php endforeach ?></tbody></table>
<?php if (!$rows): ?><div class="empty"><?= icon('receipt') ?>No transactions here.</div><?php endif ?></div>
