<?php use App\Core\{Money, Settings}; ?>
<?= field('type', 'How much', ['type' => 'select', 'required' => true, 'options' => ['partial' => 'Part of the balance'] + (Settings::on('wd_allow_full') ? ['full' => 'Everything (' . Money::format($available) . ')'] : []), 'attrs' => ['data-shows' => 'type']]) ?>
<div data-when-type="partial"><?= field('amount', 'Amount', ['type' => 'money', 'required' => true, 'hint' => 'Smallest withdrawal ' . money(Settings::get('wd_min_amount')) . '. Up to ' . Money::format($available) . ' available.']) ?></div>
<div class="cols"><?= field('method_id', 'Pay by', ['type' => 'select', 'required' => true, 'options' => $methods]) ?><?= field('details', 'MoMo number or bank account') ?></div>
<?= field('reason', 'Reason') ?>
<?php if ((float) Settings::get('wd_fee_flat') > 0 || (float) Settings::get('wd_fee_percent') > 0): ?><p class="muted">Fee: <?= implode(' plus ', array_filter([(float) Settings::get('wd_fee_flat') > 0 ? money(Settings::get('wd_fee_flat')) : '', (float) Settings::get('wd_fee_percent') > 0 ? (float) Settings::get('wd_fee_percent') . '%' : ''])) ?>, taken from the amount paid out.</p><?php endif ?>
