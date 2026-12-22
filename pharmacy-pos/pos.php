<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (!open_shift((int)$u['id'])) {
    flash('Open your cash drawer before selling.', 'warn');
    redirect('shifts.php');
}
page_header('Sell', '<button type="button" class="btn" id="held-open">Held sales</button>', 'pos'); ?>
<?= json_block('pos-config', [
    'currency' => setting('currency'),
    'role' => $u['role'],
    'maxDiscount' => setting('max_cashier_discount'),
    'needsApprover' => $u['role'] === 'cashier' && setting('rx_requires_pharmacist') === '1',
]) ?>
<div class="till">
  <section class="find">
    <label class="field"><span>Scan a barcode or search by name <kbd>F2</kbd></span>
      <input id="search" type="search" autocomplete="off" autofocus></label>
    <div id="results" class="results" aria-live="polite"></div>
  </section>
  <section class="cart" aria-label="Cart">
    <div class="cart-customer">
      <label class="field"><span>Customer</span><input id="customer" type="search" autocomplete="off" placeholder="Walk-in. Type a name or phone"></label>
      <div id="customer-results" class="pop" hidden></div>
      <div id="allergy" class="flash bad" hidden></div>
    </div>
    <div id="lines" class="lines"></div>
    <div class="sum">
      <div class="disc"><label for="discount">Discount</label>
        <input id="discount" inputmode="decimal" placeholder="0">
        <select id="discount-type" aria-label="Discount type"><option value="percent">%</option><option value="amount"><?= e(setting('currency')) ?></option></select>
      </div>
      <dl><dt>Subtotal</dt><dd id="subtotal"></dd><dt>Discount</dt><dd id="less"></dd><dt>Tax</dt><dd id="tax"></dd></dl>
      <div class="grand"><span>Total</span><strong id="total"></strong></div>
      <div class="row"><button type="button" class="btn" id="clear">Clear</button><button type="button" class="btn" id="hold">Hold <kbd>F8</kbd></button><button type="button" class="btn main" id="pay">Take payment <kbd>F4</kbd></button></div>
    </div>
  </section>
</div>

<dialog id="pay-dialog"><form id="pay-form">
  <h2>Take payment <strong id="pay-total"></strong></h2>
  <fieldset id="rx" hidden><legend>Prescription</legend>
    <?= field('Patient name', 'rx_patient', '', ['maxlength' => 150]) ?>
    <?= field('Prescriber', 'rx_prescriber', '', ['maxlength' => 150]) ?>
    <?= field('Prescription number', 'rx_reference', '', ['maxlength' => 100, 'hint' => 'Optional']) ?>
    <div id="approver" hidden><p>A pharmacist signs here.</p>
      <?= field('Pharmacist username', 'approver_username', '', ['autocomplete' => 'off']) ?>
      <?= field('Pharmacist password', 'approver_password', '', ['type' => 'password', 'autocomplete' => 'new-password']) ?></div>
  </fieldset>
  <?php foreach (METHODS as $k => $v): ?>
  <div class="tender"><label for="pay-<?= $k ?>"><?= e($v) ?></label><input id="pay-<?= $k ?>" data-method="<?= $k ?>" inputmode="decimal" autocomplete="off"><button type="button" class="btn" data-rest="<?= $k ?>">Rest</button></div>
  <?php endforeach ?>
  <p class="change" id="change" aria-live="polite"></p>
  <p class="flash err" id="pay-error" role="alert" hidden></p>
  <div class="row"><button type="button" class="btn" data-close>Back</button><button class="btn main" id="finish">Finish sale</button></div>
</form></dialog>

<dialog id="held-dialog"><h2>Held sales</h2><div id="held-list"></div><div class="row"><button type="button" class="btn" data-close>Close</button></div></dialog>
<dialog id="done-dialog"><h2>Sale complete</h2><p id="done-number"></p><p class="change" id="done-change"></p>
  <iframe id="receipt-frame" title="Receipt"></iframe>
  <div class="row"><button type="button" class="btn" id="print">Print receipt</button><button type="button" class="btn main" data-close>Next sale</button></div></dialog>
<?php page_footer('assets/js/pos.js');
