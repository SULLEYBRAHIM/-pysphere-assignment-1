<?php
/** @var string $pageTitle */
$u = current_user();
$page = basename($_SERVER['SCRIPT_NAME']);
$nav = [
    'dashboard.php' => 'Dashboard',
    'roster.php'    => 'Duty roster',
    'my_roster.php' => 'My shifts',
    'leave.php'     => 'Leave',
];
if (is_admin()) {
    $nav += [
        'staff.php'    => 'Staff',
        'reports.php'  => 'Reports',
        'settings.php' => 'Settings',
        'users.php'    => 'Users',
    ];
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e(($pageTitle ?? '') . ' · ' . setting('facility_name', 'Tetrem Health Centre')) ?></title>
<link rel="stylesheet" href="assets/css/style.css">
<meta name="csrf-token" content="<?= e(csrf_token()) ?>">
</head>
<body>
<?php if ($u): ?>
<header class="topbar no-print">
  <a class="brand" href="dashboard.php">
    <span class="brand-mark">+</span>
    <span><strong><?= e(setting('facility_name', 'Tetrem Health Centre')) ?></strong><small>Duty roster</small></span>
  </a>
  <button class="nav-toggle" aria-label="Menu" onclick="document.body.classList.toggle('nav-open')">&#9776;</button>
  <nav class="mainnav">
    <?php foreach ($nav as $href => $label): ?>
      <a href="<?= $href ?>" class="<?= $page === $href ? 'active' : '' ?>"><?= e($label) ?></a>
    <?php endforeach; ?>
  </nav>
  <div class="userbox">
    <a href="account.php" title="My account"><?= e($u['full_name'] ?? $u['username']) ?></a>
    <span class="role"><?= $u['role'] === 'admin' ? 'In-charge' : 'Staff' ?></span>
    <a href="logout.php" class="logout">Sign out</a>
  </div>
</header>
<?php endif; ?>
<main class="container<?= !empty($wide) ? ' wide' : '' ?>">
<?php foreach (take_flashes() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
