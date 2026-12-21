<?php
require __DIR__ . '/includes/bootstrap.php';
require_login('admin');
if (is_post()) {
    try {
        $disc = cents(post('max_cashier_discount'));
        if ($disc < 0 || $disc > 10000) throw new UserError('The cashier discount limit must be between 0 and 100.');
        $new = [
            'store_name' => required(post('store_name'), 'Store name', 100),
            'store_address' => limited(post('store_address'), 'Address', 300),
            'store_phone' => limited(post('store_phone'), 'Phone', 40),
            'license_no' => limited(post('license_no'), 'Licence number', 60),
            'currency' => required(post('currency'), 'Currency symbol', 5),
            'receipt_footer' => limited(post('receipt_footer'), 'Receipt footer', 300),
            'expiry_warning_days' => (string)whole(post('expiry_warning_days'), 'Expiry warning', 1, 730),
            'max_cashier_discount' => dec($disc),
            'rx_requires_pharmacist' => post('rx_requires_pharmacist') === '1' ? '1' : '0',
        ];
        $changed = array_keys(array_filter($new, fn($v, $k) => $v !== setting($k), ARRAY_FILTER_USE_BOTH));
        foreach ($new as $k => $v) run('INSERT INTO settings (name, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$k, $v]);
        if ($changed) audit('settings_changed', implode(', ', $changed));
        flash('Settings saved.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect('settings.php');
}
page_header('Settings'); ?>
<form method="post" class="panel"><?= csrf_field() ?><h2>Receipt</h2><div class="grid">
<?= field('Store name', 'store_name', setting('store_name'), ['required' => true, 'maxlength' => 100]) ?><?= field('Phone', 'store_phone', setting('store_phone'), ['maxlength' => 40]) ?><?= field('Pharmacy licence number', 'license_no', setting('license_no'), ['maxlength' => 60]) ?><?= field('Currency symbol', 'currency', setting('currency'), ['required' => true, 'maxlength' => 5]) ?></div>
<label class="field"><span>Address</span><textarea name="store_address" rows="2" maxlength="300"><?= e(setting('store_address')) ?></textarea></label>
<label class="field"><span>Receipt footer</span><textarea name="receipt_footer" rows="2" maxlength="300"><?= e(setting('receipt_footer')) ?></textarea></label>
<h2>Rules</h2><div class="grid"><?= field('Warn about expiry this many days ahead', 'expiry_warning_days', setting('expiry_warning_days'), ['type' => 'number', 'min' => 1, 'max' => 730, 'required' => true]) ?><?= field('Most a cashier can discount (%)', 'max_cashier_discount', setting('max_cashier_discount'), ['inputmode' => 'decimal', 'required' => true]) ?></div>
<?= check('A pharmacist must sign for prescription medicines sold by a cashier', 'rx_requires_pharmacist', setting('rx_requires_pharmacist') === '1') ?>
<button class="btn main">Save</button></form>
<?php page_footer();
