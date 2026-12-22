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
            'tax_id' => limited(post('tax_id'), 'Tax ID', 60),
            'return_policy' => limited(post('return_policy'), 'Return policy', 300),
            'logo' => setting('logo'),
            'currency' => required(post('currency'), 'Currency symbol', 5),
            'receipt_footer' => limited(post('receipt_footer'), 'Receipt footer', 300),
            'expiry_warning_days' => (string)whole(post('expiry_warning_days'), 'Expiry warning', 1, 730),
            'max_cashier_discount' => dec($disc),
            'rx_requires_pharmacist' => post('rx_requires_pharmacist') === '1' ? '1' : '0',
        ];
        $old = setting('logo');
        $logo = save_upload('logo', 'logo');
        if ($logo !== null) $new['logo'] = $logo;
        elseif (post('remove_logo') === '1') $new['logo'] = '';
        $changed = array_keys(array_filter($new, fn($v, $k) => $v !== setting($k), ARRAY_FILTER_USE_BOTH));
        foreach ($new as $k => $v) run('INSERT INTO settings (name, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)', [$k, $v]);
        if ($changed) audit('settings_changed', implode(', ', $changed));
        if ($old !== '' && $old !== $new['logo']) delete_upload($old);
        flash('Settings saved.');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect('settings.php');
}
page_header('Settings'); ?>
<form method="post" class="panel" enctype="multipart/form-data"><?= csrf_field() ?><h2>Receipt</h2>
<div class="photo"><img id="logo-preview" src="<?= setting('logo') !== '' ? 'uploads/' . e(setting('logo')) : 'assets/icon.svg' ?>" alt="Logo" width="120" height="120">
<div><label class="field"><span>Logo on receipts</span><input type="file" name="logo" accept="image/jpeg,image/png,image/webp" data-preview="logo-preview"><small>Black on white prints best on a thermal printer</small></label>
<?= setting('logo') !== '' ? check('Remove the logo', 'remove_logo', false) : '' ?></div></div>
<div class="grid">
<?= field('Store name', 'store_name', setting('store_name'), ['required' => true, 'maxlength' => 100]) ?><?= field('Phone', 'store_phone', setting('store_phone'), ['maxlength' => 40]) ?><?= field('Pharmacy licence number', 'license_no', setting('license_no'), ['maxlength' => 60]) ?><?= field('Tax ID', 'tax_id', setting('tax_id'), ['maxlength' => 60]) ?><?= field('Currency symbol', 'currency', setting('currency'), ['required' => true, 'maxlength' => 5]) ?></div>
<label class="field"><span>Address</span><textarea name="store_address" rows="2" maxlength="300"><?= e(setting('store_address')) ?></textarea></label>
<label class="field"><span>Return policy</span><textarea name="return_policy" rows="2" maxlength="300"><?= e(setting('return_policy')) ?></textarea></label>
<label class="field"><span>Receipt footer</span><textarea name="receipt_footer" rows="2" maxlength="300"><?= e(setting('receipt_footer')) ?></textarea></label>
<h2>Rules</h2><div class="grid"><?= field('Warn about expiry this many days ahead', 'expiry_warning_days', setting('expiry_warning_days'), ['type' => 'number', 'min' => 1, 'max' => 730, 'required' => true]) ?><?= field('Most a cashier can discount (%)', 'max_cashier_discount', setting('max_cashier_discount'), ['inputmode' => 'decimal', 'required' => true]) ?></div>
<?= check('A pharmacist must sign for prescription medicines sold by a cashier', 'rx_requires_pharmacist', setting('rx_requires_pharmacist') === '1') ?>
<button class="btn main">Save</button></form>
<?php page_footer();
