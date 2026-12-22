<?php foreach (App\Core\Session::pull('flash', []) as $f): ?>
<div class="alert <?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= icon(['success' => 'circle-check', 'error' => 'circle-x'][$f['type']] ?? 'info') ?><span><?= e($f['message']) ?></span><button type="button" data-dismiss aria-label="Dismiss"><?= icon('x') ?></button></div>
<?php endforeach ?>
