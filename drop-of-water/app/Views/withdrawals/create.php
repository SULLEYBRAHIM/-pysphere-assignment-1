<?php use App\Core\{Money, View}; ?>
<div class="head"><h1>New withdrawal request</h1></div>
<section class="card" style="max-width:640px;<?= $member ? '' : 'min-height:430px' ?>"><div class="body"><?php if (!$member): ?><?= View::partial('partials/picker', ['focus' => true]) ?><?php else: ?>
<form class="form" method="post" action="<?= url('/withdrawals') ?>"><?= csrf_field() ?><input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
<div class="person"><?= avatar($member) ?><span style="flex:1"><b><?= e($member['full_name']) ?></b><small><?= Money::format($available) ?> available</small></span><a class="btn small" href="<?= url('/withdrawals/new') ?>">Change</a></div>
<?= View::partial('partials/withdrawal_fields', ['available' => $available, 'methods' => $methods]) ?><div><button class="btn primary">Send for approval</button></div></form><?php endif ?></div></section>
