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
// Sections under each sidebar entry: [label, route, query, #fragment, permission or null for "same as the entry"].
$features = [
    'announcements' => [['Notice board', 'announcements', [], '', null], ['Publish an announcement', 'announcements', [], 'new', 'announcements.manage']],
    'members'    => [['Member register', 'members', [], '', null], ['Everyone, incl. inactive', 'members', ['status' => 'all'], '', null],
                     ['Register a member', 'members/create', [], '', 'members.manage'], ['Export to CSV', 'members/export', [], '', null]],
    'households' => [['All households', 'households', [], '', null], ['Add a household', 'households', [], 'new', 'households.manage']],
    'campaigns'  => [['Active campaigns', 'campaigns', [], '', null], ['Closed campaigns', 'campaigns', ['status' => 'closed'], '', null],
                     ['Start a campaign', 'campaigns', [], 'new', 'campaigns.manage']],
    'payments'   => [['All payments', 'payments', [], '', null], ['Awaiting confirmation', 'payments', ['status' => 'pending'], '', null],
                     ['Record a payment', 'payments/create', [], '', 'payments.record'], ['Export to CSV', 'payments/export', [], '', null]],
    'reversals'  => [['Reversal requests', 'reversals', [], '', null], ['Request a reversal', 'reversals', [], 'new', 'reversals.request']],
    'expenses'   => [['All expenses', 'expenses', [], '', null], ['Awaiting approval', 'expenses', ['status' => 'pending'], '', null],
                     ['Approved, to pay', 'expenses', ['status' => 'approved'], '', null], ['New expense request', 'expenses', [], 'new', 'expenses.request']],
    'banking'    => [['Accounts', 'banking', [], '', null], ['Add an account', 'banking', [], 'new', 'banking.manage']],
    'ledger'     => [['Journal and trial balance', 'ledger', [], '', null], ['Printable trial balance', 'reports/view', ['type' => 'trial'], '', 'reports.view']],
    'reports'    => [['All reports', 'reports', [], '', null],
                     ['Contribution summary', 'reports/view', ['type' => 'summary'], '', null], ['Payments register', 'reports/view', ['type' => 'payments'], '', null],
                     ['Arrears list', 'reports/view', ['type' => 'arrears'], '', null], ['Income and expenditure', 'reports/view', ['type' => 'funds'], '', null],
                     ['Trial balance', 'reports/view', ['type' => 'trial'], '', null], ['Expenditure register', 'reports/view', ['type' => 'expenses'], '', null],
                     ['Meeting attendance', 'reports/view', ['type' => 'attendance'], '', null]],
    'meetings'   => [['All meetings', 'meetings', [], '', null], ['Schedule a meeting', 'meetings', [], 'new', 'meetings.manage']],
    'welfare'    => [['Welfare events', 'welfare', [], '', null], ['Record an event', 'welfare', [], 'new', 'welfare.manage']],
    'elections'  => [['Current office holders', 'elections', [], 'holders', null], ['Record an election', 'elections', [], 'new-election', 'elections.manage'],
                     ['Record an office holder', 'elections', [], 'new-holder', 'elections.manage'], ['Past office holders', 'elections', [], 'past', null]],
    'assets'     => [['Asset register', 'assets', [], '', null], ['Add an asset', 'assets', [], 'new', 'assets.manage']],
    'documents'  => [['Document library', 'documents', [], '', null], ['Upload a document', 'documents', [], 'new', 'documents.manage']],
    'users'      => [['User accounts', 'users', [], '', null], ['Create an account', 'users', [], 'new', null], ['What each role can do', 'users', [], 'roles', null]],
    'settings'   => [['Organisation and policy', 'settings', [], 'organisation', null], ['Monthly savings rate', 'settings', [], 'rates', null],
                     ['Funds and ledger accounts', 'settings', [], 'funds', null]],
];
$route = (string) ($_GET['r'] ?? 'dashboard');
$current = explode('/', $route)[0];
$query = array_diff_key($_GET, ['r' => 1, 'page' => 1]);
$subItems = static function (string $key, string $perm) use ($features, $auth, $route, $query): array {
    $items = [];
    foreach ($features[$key] ?? [] as [$label, $r, $params, $hash, $need]) {
        if (!$auth->can($need ?? $perm)) continue;
        $items[] = [
            'label'  => $label,
            'href'   => url($r, $params) . ($hash !== '' ? '#' . $hash : ''),
            'active' => $hash === '' && $r === $route && $params == $query,
        ];
    }
    return count($items) >= 2 ? $items : [];
};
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
    <button type="button" class="nav-close" data-close-nav aria-controls="sidebar" aria-label="Hide menu"><span aria-hidden="true">&times;</span></button>
    <a class="brand" href="<?= e(url('dashboard')) ?>">
        <img src="assets/adiebo-yass-logo.png" alt="" width="52" height="40">
        <span><strong><?= e($orgName) ?></strong><small><?= e($app->settings->get('org_motto')) ?></small></span>
    </a>
    <nav aria-label="Main">
        <?php foreach ($nav as $group => $items):
            $visible = array_filter($items, fn ($i) => $auth->can($i[2]));
            if (!$visible) continue; ?>
            <p class="nav-group"><?= e($group) ?></p>
            <?php foreach ($visible as [$key, $label, $perm]):
                $here = $current === $key;
                $link = '<a href="' . e(url($key)) . '"' . ($here ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a>';
                $subs = $subItems($key, $perm);
                if (!$subs) { echo $link; continue; } ?>
                <div class="nav-item<?= $here ? ' open' : '' ?>" data-nav-item="<?= e($key) ?>">
                    <div class="nav-row"><?= $link ?><button type="button" class="nav-sub-toggle" aria-expanded="<?= $here ? 'true' : 'false' ?>" aria-controls="nav-sub-<?= e($key) ?>" aria-label="<?= e($label) ?> sections"><span aria-hidden="true"></span></button></div>
                    <div class="nav-sub" id="nav-sub-<?= e($key) ?>"<?= $here ? '' : ' hidden' ?>>
                        <?php foreach ($subs as $sub): ?>
                            <a href="<?= e($sub['href']) ?>"<?= $sub['active'] ? ' class="current" aria-current="page"' : '' ?>><?= e($sub['label']) ?></a>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </nav>
</aside>
<div class="nav-backdrop" data-close-nav></div>
<div class="main-col">
    <header class="topbar">
        <button type="button" class="nav-toggle" data-toggle-nav aria-controls="sidebar" aria-expanded="false" aria-label="Show or hide menu"><span class="nav-toggle-icon" aria-hidden="true"></span>Menu</button>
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
