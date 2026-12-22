<?php use App\Core\{Clock, Money, View}; use App\Models\Member; ?>
<div class="head"><h1>Record a contribution</h1></div>
<?php if (!$member): ?>
<section class="card" style="max-width:640px;min-height:430px"><div class="body"><?= View::partial('partials/picker', ['focus' => true]) ?></div></section>
<?php else: [$tone, $word] = Member::position($member); ?>
<form id="pay-form" class="two" method="post" action="<?= url('/contributions') ?>"><?= csrf_field() . once_field() ?><input type="hidden" name="member_id" value="<?= (int) $member['id'] ?>">
<section class="card"><div class="body form" style="gap:20px">
  <div class="person pay"><?= avatar($member) ?><span style="flex:1"><b><?= e($member['full_name']) ?></b><small><?= e($member['member_no']) ?> · <?= e($member['phone']) ?></small></span><?= badge($tone, $word) ?><a class="btn small" href="<?= url('/contributions/new') ?>">Change</a></div>
  <?php if ($owed['days']): ?><div class="alert warn"><?= icon('triangle-alert') ?><span><?= plural($owed['days'], 'day') ?> unpaid since <?= fdate($owed['since']) ?> (<?= Money::format($owed['amount']) ?>). Any payment clears these first.</span></div><?php endif ?>
  <?php $periods = ['amount' => 'Amount', 'days' => 'Days', 'weeks' => 'Weeks', 'months' => 'Months', 'until' => 'Up to a date'] + ($owed['days'] ? ['arrears' => 'Missed days'] : []); $chosen = old('period_type', 'amount'); ?>
  <fieldset style="border:0;padding:0;margin:0"><legend style="font-weight:600;font-size:.92rem;padding:0 0 6px">Paying by</legend><div class="segments"><?php foreach ($periods as $key => $text): ?><label><input type="radio" name="period_type" value="<?= $key ?>"<?= $chosen === $key ? ' checked' : '' ?>><span><?= $text ?></span></label><?php endforeach ?></div></fieldset>
  <div class="cols">
    <div id="quantity-field" hidden><?= field('quantity', 'Number of days', ['type' => 'number', 'quiet' => true, 'value' => 1, 'attrs' => ['min' => 1, 'max' => 3660, 'inputmode' => 'numeric']]) ?></div>
    <div id="until-field" hidden><?= field('until', 'Paid up to and including', ['type' => 'date', 'quiet' => true]) ?></div>
    <?= field('amount', 'Amount received', ['type' => 'money', 'required' => true, 'attrs' => ['autofocus' => '']]) ?>
  </div>
  <?php $options = []; $needs = []; foreach ($methods as $x) { $options[$x['id']] = $x['name']; if ($x['needs_reference']) { $needs[] = $x['id']; } } ?>
  <div class="cols"><?= field('method_id', 'Payment method', ['type' => 'select', 'required' => true, 'options' => $options, 'attrs' => ['data-shows' => 'method']]) ?>
    <div data-when-method="<?= implode(' ', $needs) ?>"><?= field('external_reference', 'Transaction reference', ['required' => true, 'hint' => 'From the MoMo message or bank slip.']) ?></div></div>
  <div class="cols"><?php if (can('contributions.backdate')): ?><?= field('date', 'Date received', ['type' => 'date', 'required' => true, 'value' => Clock::today(), 'attrs' => ['max' => Clock::today(), 'min' => $member['registration_date']]]) ?><?php endif ?><?= field('notes', 'Notes') ?></div>
  <?php if (isset($GLOBALS['form_errors']['confirm_duplicate'])): ?><?= toggle('confirm_duplicate', 'This is a separate payment, record it', false) ?><?php endif ?>
  <div><button class="btn primary"><?= icon('check') ?>Record payment</button></div>
</div></section>
<aside class="quote" aria-live="polite"><p>This payment covers</p><div><div class="days" data-q="days">0 days</div><p data-q="range">Enter an amount to see the days it covers</p></div>
  <p data-q="error" style="color:#ffc9c4"></p>
  <dl class="rows"><div><dt>Amount</dt><dd data-q="amount">–</dd></div><div><dt>Daily rate</dt><dd data-q="rate"><?= e($rate) ?></dd></div><div><dt>Paid up to now</dt><dd data-q="previous"><?= fdate($member['covered_until']) ?></dd></div><div><dt>New expiry date</dt><dd data-q="expiry">–</dd></div><div><dt>Next payment date</dt><dd data-q="next">–</dd></div><div><dt>Credit carried forward</dt><dd data-q="credit"><?= money($member['unapplied_credit']) ?></dd></div></dl>
  <small><span data-q="used"></span><span data-q="arrears"></span></small></aside>
</form>
<?php endif ?>
