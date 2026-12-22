<?php use App\Core\{Clock, Settings}; $m = $member ?? []; $v = static fn ($k, $d = '') => $m[$k] ?? $d; ?>
<div class="head"><div><h1><?= $member ? 'Edit member' : 'Register a member' ?></h1><p><?= $member ? e($member['member_no']) : 'The Member ID is created when you save.' ?></p></div></div>
<form class="stack-gap" style="max-width:900px" method="post" enctype="multipart/form-data" action="<?= $member ? url('/members/' . $member['id']) : url('/members') ?>"><?= csrf_field() ?>
<section class="card"><header><h2>Personal details</h2></header><div class="body form">
  <div class="cols"><?= field('full_name', 'Full name', ['required' => true, 'value' => $v('full_name')]) ?><?= field('photo', 'Profile picture', ['type' => 'file', 'hint' => 'JPG, PNG or WebP, up to 2 MB.', 'attrs' => ['accept' => 'image/jpeg,image/png,image/webp']]) ?></div>
  <div class="cols"><?= field('gender', 'Gender', ['type' => 'select', 'required' => true, 'value' => $v('gender'), 'options' => ['' => 'Choose', 'Female' => 'Female', 'Male' => 'Male']]) ?><?= field('date_of_birth', 'Date of birth', ['type' => 'date', 'required' => true, 'value' => $v('date_of_birth'), 'attrs' => ['max' => Clock::today()]]) ?></div>
  <div class="cols"><?= field('phone', 'Phone number', ['type' => 'tel', 'required' => true, 'value' => $v('phone'), 'attrs' => ['placeholder' => '024 123 4567']]) ?><?= field('email', 'Email address', ['type' => 'email', 'value' => $v('email')]) ?></div>
  <div class="cols"><?= field('address', 'Residential address', ['required' => true, 'value' => $v('address')]) ?><?= field('occupation', 'Occupation', ['value' => $v('occupation')]) ?></div>
  <div class="cols"><?= field('next_of_kin', 'Next of kin', ['required' => true, 'value' => $v('next_of_kin')]) ?><?= field('next_of_kin_contact', 'Next of kin contact', ['type' => 'tel', 'required' => true, 'value' => $v('next_of_kin_contact')]) ?></div>
</div></section>
<section class="card"><header><h2>Contribution</h2></header><div class="body form">
  <?php if (!$member): ?>
  <div class="cols"><?= field('registration_date', 'Registration date', ['type' => 'date', 'required' => true, 'value' => Clock::today(), 'attrs' => ['max' => Clock::today()]]) ?>
    <?php $options = []; foreach ($plans as $p) { $options[$p['id']] = $p['name'] . ', ' . money($p['daily_amount']) . ' a day'; } ?>
    <?= field('plan_id', 'Daily contribution', ['type' => 'select', 'required' => true, 'options' => $options + ['custom' => 'Individual amount'], 'attrs' => ['data-shows' => 'plan']]) ?>
    <div data-when-plan="custom"><?= field('daily_amount', 'Amount per day', ['type' => 'money', 'required' => true]) ?></div></div>
  <div class="cols"><?= field('start_mode', 'Contributions start', ['type' => 'select', 'required' => true, 'options' => ['fixed' => 'On a date I choose', 'first_payment' => 'On the day of the first payment'], 'attrs' => ['data-shows' => 'start']]) ?>
    <div data-when-start="fixed"><?= field('start_date', 'Contribution start date', ['type' => 'date', 'required' => true, 'value' => Clock::today(), 'hint' => 'Days are owed from this date.']) ?></div></div>
  <?php endif ?>
  <?php if (can('members.view_all')): ?><div class="cols"><?= field('collector_id', 'Assigned collector', ['type' => 'select', 'value' => $v('collector_id'), 'options' => ['' => 'Nobody yet'] + $collectors]) ?><span></span></div><?php endif ?>
  <?php if (!$member): ?><?= toggle('portal', 'Create a member login', old('portal', Settings::get('member_portal_auto')) === '1', 'The member can check savings, receipts and reminders on a phone.') ?><?php endif ?>
</div></section>
<div class="actions"><button class="btn primary"><?= $member ? 'Save changes' : 'Register member' ?></button><a class="btn" href="<?= $member ? url('/members/' . $member['id']) : url('/members') ?>">Cancel</a></div>
</form>
