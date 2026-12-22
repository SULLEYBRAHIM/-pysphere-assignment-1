<?php use App\Core\{Auth, Settings}; ?>
<div class="head no-print"><h1>Receipt</h1><div class="actions"><button class="btn" data-print><?= icon('printer') ?>Print</button><a class="btn" href="<?= url("/receipts/{$r['id']}/pdf") ?>"><?= icon('download') ?>PDF</a>
<?php if (Auth::isMember()): ?><a class="btn" href="<?= url('/my/contributions') ?>">All contributions</a><?php else: ?><a class="btn" href="<?= url('/transactions/' . $r['transaction_id']) ?>">Transaction</a><?php if (can('contributions.create')): ?><a class="btn primary" href="<?= url('/contributions/new') ?>">Next contribution</a><?php endif ?><?php endif ?></div></div>
<article class="receipt">
  <?php if ($r['status'] === 'reversed'): ?><div class="void">REVERSED</div><?php endif ?>
  <div class="top-logo"><img src="<?= e(url('/logo')) ?>" alt=""><b style="font-size:1.15rem"><?= e(Settings::get('org_name')) ?></b><small><?= e(Settings::get('org_motto')) ?></small><small><?= e(implode(' · ', array_filter([Settings::get('org_address'), Settings::get('org_phone')]))) ?></small></div>
  <h2><?= $r['data']['type'] === 'contribution' ? 'Contribution receipt' : 'Withdrawal receipt' ?></h2><div class="sum"><?= money($r['data']['amount']) ?></div>
  <dl class="rows"><?php foreach ($lines as $label => $value): ?><div><dt><?= e($label) ?></dt><dd><?= e($value) ?></dd></div><?php endforeach ?></dl>
  <div class="foot"><?= $qr ?><small>Scan to check this receipt</small><small><?= e(Settings::get('receipt_footer')) ?></small></div>
</article>
