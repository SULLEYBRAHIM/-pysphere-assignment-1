<?php
use App\Core\{Clock, Money};
use App\Models\Member;
[$tone, $word] = Member::position($m);
$now = $plan['now'];
$planName = static fn ($p) => $p['plan_name'] ?? 'Individual amount';
?>
<div class="head">
  <div class="person" style="gap:16px"><?= avatar($m, 'big') ?><span><h1><?= e($m['full_name']) ?></h1><p><?= e($m['member_no']) ?> · <?= e($m['phone']) ?></p><p style="margin-top:6px"><?= badge($m['status']) ?> <?php if ($m['status'] === 'Active'): ?><?= badge($tone, $word) ?><?php endif ?></p></span></div>
  <div class="actions">
    <?php if ($m['status'] === 'Active' && can('contributions.create')): ?><a class="btn primary" href="<?= url('/contributions/new', ['member' => $m['id']]) ?>"><?= icon('hand-coins') ?>Record contribution</a><?php endif ?>
    <?php if (can('withdrawals.create') && $available > 0): ?><a class="btn" href="<?= url('/withdrawals/new', ['member' => $m['id']]) ?>"><?= icon('banknote-arrow-down') ?>Withdraw</a><?php endif ?>
    <a class="btn" href="<?= url('/calendar', ['member' => $m['id']]) ?>"><?= icon('calendar-days') ?>Calendar</a>
    <a class="btn" href="<?= url('/statements/' . $m['id']) ?>"><?= icon('file-text') ?>Statement</a>
    <?php if (can('members.edit')): ?><a class="btn" href="<?= url('/members/' . $m['id'] . '/edit') ?>"><?= icon('pencil') ?>Edit</a><?php endif ?>
    <?php if (can('members.plan') || can('members.status') || can('members.portal') || can('charges.create')): ?>
    <details class="menu"><summary class="btn" aria-label="More actions"><?= icon('ellipsis') ?>More</summary><div class="menu-panel narrow">
      <?php if (can('members.plan')): ?><button type="button" data-dialog="#plan-dialog"><?= icon('coins') ?>Change daily amount</button><?php endif ?>
      <?php if (can('members.status')): ?><button type="button" data-dialog="#status-dialog"><?= icon('user-cog') ?>Change status</button><?php endif ?>
      <?php if (can('members.portal')): ?><button type="button" data-dialog="#login-dialog"><?= icon('key-round') ?><?= $m['portal_username'] ? 'Reset login password' : 'Create member login' ?></button><?php endif ?>
      <?php if (can('charges.create')): ?><button type="button" data-dialog="#charge-dialog"><?= icon('receipt') ?>Charge a fee</button><?php endif ?>
    </div></details><?php endif ?>
  </div>
</div>
<?= App\Core\View::partial('partials/new_login', ['new_login' => $new_login]) ?>
<?php if ($owed['days']): ?><div class="alert error"><?= icon('triangle-alert') ?><span><?= plural($owed['days'], 'day') ?> unpaid since <?= fdate($owed['since']) ?>. <?= Money::format($owed['amount']) ?> brings the account up to date to yesterday.</span></div><?php endif ?>
<div class="two">
  <div class="stack-gap">
    <section class="card"><header><h2>Contribution cover</h2></header><div class="body half" style="gap:6px 40px">
      <dl class="rows"><div><dt>Daily contribution</dt><dd><?= money($now['daily_amount']) ?></dd></div><div><dt>Plan</dt><dd><?= e($planName($now)) ?></dd></div><div><dt>Started</dt><dd><?= $m['contribution_start_date'] ? fdate($m['contribution_start_date']) : 'With the first payment' ?></dd></div><div><dt>Days paid in total</dt><dd><?= number_format($days_paid) ?></dd></div></dl>
      <dl class="rows"><div><dt>Expiry date</dt><dd><?= fdate($m['covered_until']) ?></dd></div><div><dt>Next payment date</dt><dd><?= fdate($m['next_payment_date']) ?></dd></div><div><dt>Credit carried forward</dt><dd><?= money($m['unapplied_credit']) ?></dd></div><div><dt>Last payment</dt><dd><?= fdate($m['last_payment_at']) ?></dd></div></dl>
      <?php if ($plan['next']): ?><p class="muted">Changes to <?= money($plan['next']['daily_amount']) ?> on <?= fdate($plan['next']['effective_from']) ?>.</p><?php endif ?>
    </div></section>
    <section class="card"><header><h2>Latest transactions</h2><?php if (can('transactions.view')): ?><a href="<?= url('/transactions', ['q' => $m['member_no']]) ?>">See all</a><?php endif ?></header><?= App\Core\View::partial('partials/transactions', ['rows' => $transactions, 'member' => false, 'staff' => can('transactions.view')]) ?></section>
    <section class="card"><header><h2>Changes to this account</h2></header><div class="body half" style="gap:16px 40px">
      <div><h3>Daily amount</h3><div class="rows" style="margin-top:8px"><?php foreach ($plans as $p): ?><div><span><b><?= money($p['daily_amount']) ?></b><?= $p['superseded_at'] ? ' <small>replaced</small>' : '' ?><br><small><?= e($planName($p)) ?><?= $p['reason'] ? '. ' . e($p['reason']) : '' ?></small></span><small class="nowrap">from <?= fdate($p['effective_from']) ?></small></div><?php endforeach ?></div></div>
      <div><h3>Status</h3><div class="rows" style="margin-top:8px"><?php foreach ($statuses as $s): ?><div><span><?= badge($s['status']) ?><br><small><?= e($s['reason']) ?><?= $s['staff'] ? ' (' . e($s['staff']) . ')' : '' ?></small></span><small class="nowrap"><?= fdate($s['effective_from']) ?></small></div><?php endforeach ?></div></div>
    </div></section>
  </div>
  <div class="stack-gap">
    <section class="card"><header><h2>Savings</h2></header><div class="body"><dl class="rows">
      <div><dt>Total saved</dt><dd><?= money($m['total_deposits']) ?></dd></div><div><dt>Withdrawn</dt><dd><?= money($m['total_withdrawals']) ?></dd></div><div><dt>Fees</dt><dd><?= money($m['total_charges']) ?></dd></div><div><dt>Balance</dt><dd><?= money($m['balance']) ?></dd></div>
      <?php if ($reserved): ?><div><dt>Held for approved withdrawals</dt><dd><?= Money::format($reserved) ?></dd></div><?php endif ?><div><dt>Available to withdraw</dt><dd style="font-size:1.3rem"><?= Money::format($available) ?></dd></div>
    </dl></div></section>
    <section class="card"><header><h2>Personal details</h2></header><div class="body"><dl class="rows">
      <?php foreach (['Gender' => $m['gender'], 'Date of birth' => fdate($m['date_of_birth']), 'Email' => $m['email'], 'Address' => $m['address'], 'Occupation' => $m['occupation'], 'Next of kin' => $m['next_of_kin'], 'Next of kin contact' => $m['next_of_kin_contact'], 'Registered' => fdate($m['registration_date']), 'Collector' => $m['collector_name'] ?: 'Not assigned', 'Member login' => $m['portal_username'] ? ($m['portal_last_login'] ? 'Last used ' . fdate($m['portal_last_login']) : 'Not used yet') : 'None'] as $label => $value): ?><div><dt><?= $label ?></dt><dd><?= e($value ?: '–') ?></dd></div><?php endforeach ?>
    </dl></div></section>
  </div>
</div>
<?php if (can('members.plan')): $options = []; foreach ($plan_options as $p) { $options[$p['id']] = $p['name'] . ', ' . money($p['daily_amount']); } ?>
<dialog id="plan-dialog"><form class="inner" method="post" action="<?= url('/members/' . $m['id'] . '/plan') ?>"><?= csrf_field() ?><h2>Change daily amount</h2><p class="muted">Days already paid keep the amount they were paid at.</p>
  <?= field('plan_id', 'Plan', ['type' => 'select', 'required' => true, 'value' => $now['plan_id'] ?? 'custom', 'options' => $options + ['custom' => 'Individual amount'], 'attrs' => ['data-shows' => 'plan']]) ?>
  <div data-when-plan="custom"><?= field('daily_amount', 'Amount per day', ['type' => 'money', 'required' => true, 'value' => $now['daily_amount']]) ?></div>
  <?= field('effective_from', 'Starts on', ['type' => 'date', 'required' => true, 'value' => Clock::today(), 'attrs' => ['min' => Clock::today()]]) ?><?= field('plan_reason', 'Reason') ?>
  <div class="actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary">Change amount</button></div></form></dialog>
<?php endif; if (can('members.status')): ?>
<dialog id="status-dialog"><form class="inner" method="post" action="<?= url('/members/' . $m['id'] . '/status') ?>"><?= csrf_field() ?><h2>Change status</h2><p class="muted">Days while an account is suspended or closed are never owed. An account closes only when its balance is zero.</p>
  <?= field('status', 'New status', ['type' => 'select', 'required' => true, 'options' => array_combine($transitions, $transitions)]) ?><?= field('reason', 'Reason', ['required' => true]) ?>
  <div class="actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary">Change status</button></div></form></dialog>
<?php endif; if (can('members.portal')): ?>
<dialog id="login-dialog"><form class="inner" method="post" action="<?= url('/members/' . $m['id'] . '/login') ?>"><?= csrf_field() ?><h2><?= $m['portal_username'] ? 'Reset login password' : 'Create member login' ?></h2><p class="muted">A temporary password appears on the next page<?= $m['portal_username'] ? '; the old one stops working and open sessions end' : '' ?>.</p>
  <div class="actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary"><?= $m['portal_username'] ? 'Reset password' : 'Create login' ?></button></div></form></dialog>
<?php endif; if (can('charges.create')): ?>
<dialog id="charge-dialog"><form class="inner" method="post" action="<?= url('/members/' . $m['id'] . '/charge') ?>"><?= csrf_field() . once_field() ?><h2>Charge a fee</h2><p class="muted">This comes out of the savings balance (<?= Money::format($available) ?> available). Paid days are not affected.</p>
  <?= field('charge_amount', 'Amount', ['type' => 'money', 'required' => true]) ?><?= field('charge_reason', 'Reason', ['required' => true, 'hint' => 'The member sees this on the statement.']) ?>
  <div class="actions"><button type="button" class="btn" data-close>Cancel</button><button class="btn primary">Charge fee</button></div></form></dialog>
<?php endif ?>
