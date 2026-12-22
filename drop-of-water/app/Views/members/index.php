<?php use App\Controllers\MemberController; use App\Core\Money; use App\Models\Member; ?>
<div class="head"><div><h1>Members</h1><p><?= plural($result['total'], 'member') ?><?= array_filter($filters) ? ' match' : '' ?></p></div><div class="actions"><?php if (can('members.create')): ?><a class="btn primary" href="<?= url('/members/new') ?>"><?= icon('user-plus') ?>Register member</a><?php endif ?></div></div>
<section class="card">
  <form class="filters" data-auto method="get" action="<?= url('/members') ?>">
    <div class="field search"><label for="q">Search</label><input id="q" type="search" name="q" data-focus value="<?= e($filters['q']) ?>" placeholder="Name, Member ID or phone"></div>
    <?= field('position', 'Standing', ['type' => 'select', 'quiet' => true, 'value' => $filters['position'], 'options' => MemberController::POSITIONS]) ?>
    <?= field('status', 'Account status', ['type' => 'select', 'quiet' => true, 'value' => $filters['status'], 'options' => ['' => 'All except archived'] + Member::STATUSES]) ?>
    <?php if (can('members.view_all')): ?><?= field('collector', 'Collector', ['type' => 'select', 'quiet' => true, 'value' => $filters['collector'] ?: '', 'options' => ['' => 'All collectors'] + $collectors]) ?><?php endif ?>
    <?php if (array_filter($filters)): ?><a class="btn" href="<?= url('/members') ?>">Clear</a><?php endif ?>
  </form>
  <div class="table"><table class="stack-table"><thead><tr><th>Member</th><th>Phone</th><th>Standing</th><th>Paid up to</th><th class="r">Owes</th><th class="r">Balance</th><th></th></tr></thead><tbody>
  <?php foreach ($result['rows'] as $m): [$tone, $word] = Member::position($m); $owed = $outstanding[$m['id']]; ?><tr>
    <td><span class="person"><?= avatar($m) ?><span><a class="strong" href="<?= url('/members/' . $m['id']) ?>"><?= e($m['full_name']) ?></a><small><?= e($m['member_no']) ?></small></span></span></td>
    <td class="nowrap"><?= e($m['phone']) ?></td><td><?= badge($m['status'] === 'Active' ? $tone : $m['status'], $word) ?></td><td class="nowrap"><?= fdate($m['covered_until']) ?></td>
    <td class="r"><?= $owed['days'] ? Money::format($owed['amount']) . '<br><small>' . plural($owed['days'], 'day') . '</small>' : '–' ?></td><td class="r strong"><?= money($m['balance']) ?></td>
    <td class="r"><?php if ($m['status'] === 'Active' && can('contributions.create')): ?><a class="btn small" href="<?= url('/contributions/new', ['member' => $m['id']]) ?>">Collect</a><?php endif ?></td>
  </tr><?php endforeach ?></tbody></table>
  <?php if (!$result['rows']): ?><div class="empty"><?= icon('users') ?><?= array_filter($filters) ? 'No member matches these filters.' : 'No members yet. Register the first one to start collecting.' ?></div><?php endif ?></div>
  <?= pager($result) ?>
</section>
