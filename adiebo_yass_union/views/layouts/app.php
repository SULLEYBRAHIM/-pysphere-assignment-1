<?php
/** @var Ayu\Core\App $app */
$nav = [
    'Overview' => [
        ['dashboard', 'Dashboard', 'dashboard.view', 'home'],
        ['portal', 'My account', 'portal.view', 'home'],
        ['announcements', 'Announcements', 'announcements.view', 'megaphone'],
    ],
    'Membership' => [
        ['members', 'Members', 'members.view', 'users'],
        ['households', 'Households', 'households.view', 'house'],
    ],
    'Finance' => [
        ['campaigns', 'Contributions', 'campaigns.view', 'layers'],
        ['payments', 'Payments', 'payments.view', 'wallet'],
        ['reversals', 'Reversals', 'reversals.view', 'undo'],
        ['expenses', 'Expenses', 'expenses.view', 'receipt'],
        ['banking', 'Banking', 'banking.view', 'bank'],
        ['ledger', 'Ledger', 'ledger.view', 'book'],
        ['reports', 'Reports', 'reports.view', 'chart'],
    ],
    'Union life' => [
        ['meetings', 'Meetings', 'meetings.view', 'calendar'],
        ['welfare', 'Welfare', 'welfare.view', 'heart'],
        ['elections', 'Elections & offices', 'elections.view', 'flag'],
        ['assets', 'Assets', 'assets.view', 'box'],
        ['documents', 'Documents', 'documents.view', 'file'],
    ],
    'Administration' => [
        ['users', 'User accounts', 'users.manage', 'key'],
        ['settings', 'Settings', 'settings.manage', 'cog'],
        ['audit', 'Audit trail', 'audit.view', 'shield'],
    ],
];
$current = explode('/', (string) ($_GET['r'] ?? 'dashboard'))[0];
$flashes = Ayu\Core\Session::takeFlashes();
$orgName = $app->settings->get('org_name');
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($title ?? 'Dashboard') . ' · ' . $orgName) ?></title>
<link rel="icon" href="assets/adiebo-yass-logo.png">
<link rel="stylesheet" href="assets/app.css?v=<?= AYU_VERSION ?>">
<script src="assets/app.js?v=<?= AYU_VERSION ?>" defer></script>
</head>
<body class="app">
<a class="skip-link" href="#main">Skip to content</a>
<aside class="sidebar" id="sidebar">
    <a class="brand" href="<?= e(url('dashboard')) ?>">
        <img src="assets/adiebo-yass-logo.png" alt="" width="52" height="40">
        <span><strong><?= e($orgName) ?></strong><small><?= e($app->settings->get('org_motto')) ?></small></span>
    </a>
    <nav aria-label="Main">
        <?php foreach ($nav as $group => $items):
            $visible = array_filter($items, fn ($i) => $auth->can($i[2]));
            if (!$visible) continue; ?>
            <p class="nav-group"><?= e($group) ?></p>
            <?php foreach ($visible as [$route, $label]): ?>
                <a href="<?= e(url($route)) ?>" class="<?= $current === $route ? 'active' : '' ?>"<?= $current === $route ? ' aria-current="page"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="main-col">
    <header class="topbar">
        <button type="button" class="nav-toggle" data-toggle-nav aria-controls="sidebar" aria-expanded="false">Menu</button>
        <div class="topbar-title"><?= e($title ?? '') ?></div>
        <div class="topbar-user">
            <span class="who"><strong><?= e($user['full_name']) ?></strong><small><?= e(role_label($user['role'])) ?></small></span>
            <a class="btn btn-ghost btn-sm" href="<?= e(url('account/password')) ?>">Password</a>
            <form method="post" action="<?= e(url('logout')) ?>"><?= csrf_field() ?><button class="btn btn-ghost btn-sm">Sign out</button></form>
        </div>
    </header>
    <main id="main" class="content">
        <?php foreach ($flashes as $f): ?>
            <div class="flash flash-<?= e($f['type']) ?>" role="<?= $f['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
    <footer class="footer"><?= e($orgName) ?> management system v<?= AYU_VERSION ?></footer>
</div>
</body>
</html>
