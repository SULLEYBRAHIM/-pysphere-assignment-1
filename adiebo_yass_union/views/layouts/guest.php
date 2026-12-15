<?php $flashes = Ayu\Core\Session::takeFlashes(); $orgName = $app->settings->get('org_name'); ?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Sign in') . ' · ' . $orgName) ?></title>
<link rel="icon" href="assets/adiebo-yass-logo.png">
<link rel="stylesheet" href="assets/app.css?v=<?= AYU_VERSION ?>">
<script src="assets/app.js?v=<?= AYU_VERSION ?>" defer></script>
</head>
<body class="guest">
<main class="guest-card<?= !empty($wide) ? ' wide' : '' ?>">
    <div class="guest-brand">
        <img src="assets/adiebo-yass-logo.png" alt="<?= e($orgName) ?> crest" width="120" height="90">
        <h1><?= e($orgName) ?></h1>
        <p><?= e($app->settings->get('org_motto')) ?></p>
    </div>
    <?php foreach ($flashes as $f): ?>
        <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
    <?php endforeach; ?>
    <?= $content ?>
</main>
</body>
</html>
