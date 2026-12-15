<?php $orgName = $app->settings->get('org_name'); ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Document') . ' · ' . $orgName) ?></title>
<link rel="stylesheet" href="assets/print.css?v=<?= AYU_VERSION ?>">
<script src="assets/app.js?v=<?= AYU_VERSION ?>" defer></script>
</head>
<body>
<div class="actions">
    <button type="button" data-print>Print / save as PDF</button>
    <a href="<?= e($back ?? url('dashboard')) ?>">Back</a>
</div>
<article class="paper">
    <header class="letterhead">
        <img src="assets/adiebo-yass-logo.png" alt="" width="110" height="82">
        <div>
            <h1><?= e($orgName) ?></h1>
            <p class="motto"><?= e($app->settings->get('org_motto')) ?></p>
            <p class="contact"><?= e(implode(' · ', array_filter([$app->settings->get('org_address'), $app->settings->get('org_phone'), $app->settings->get('org_email')]))) ?></p>
        </div>
    </header>
    <h2 class="doc-title"><?= e($title ?? '') ?></h2>
    <?= $content ?>
    <footer class="doc-footer">
        <span>Generated <?= e(date('d M Y, H:i')) ?> by <?= e($user['full_name'] ?? '') ?></span>
        <span><?= e($orgName) ?> management system</span>
    </footer>
</article>
</body>
</html>
