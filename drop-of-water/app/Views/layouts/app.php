<?php
use App\Core\{Auth, Csrf, Database, Request, Settings};
use App\Services\NotificationService;

$user = Auth::user();
$inbox = NotificationService::inbox($user);
$path = Request::$path;
$waiting = ['tx' => 0, 'wd' => 0];
if (can('transactions.approve')) { $waiting['tx'] = (int) Database::value("SELECT COUNT(*) FROM transactions WHERE status='pending'"); }
if (can('withdrawals.approve')) { $waiting['wd'] = (int) Database::value("SELECT COUNT(*) FROM withdrawal_requests WHERE status='pending'"); }
// [heading => [[path, icon, label, permission, count]]]
$menu = Auth::isMember() ? ['My savings' => [
    ['/my', 'layout-dashboard', 'Overview', true], ['/my/contributions', 'coins', 'Contributions', true], ['/my/calendar', 'calendar-days', 'Calendar', true],
    ['/my/withdrawals', 'banknote-arrow-down', 'Withdrawals', true], ['/statements/' . $user['member_id'], 'file-text', 'Statements', true], ['/my/profile', 'user', 'My details', true],
]] : [
    'Daily work' => [
        ['/', 'layout-dashboard', 'Dashboard', can('dashboard.view')], ['/contributions/new', 'hand-coins', 'Record contribution', can('contributions.create')],
        ['/members', 'users', 'Members', can('members.view')], ['/calendar', 'calendar-days', 'Calendar', can('members.view')],
        ['/transactions', 'arrow-left-right', 'Transactions', can('transactions.view'), $waiting['tx']], ['/withdrawals', 'banknote-arrow-down', 'Withdrawals', can('withdrawals.view'), $waiting['wd']],
        ['/reports', 'chart-column', 'Reports', can('reports.view')],
    ],
    'Administration' => [
        ['/plans', 'layers', 'Contribution plans', can('plans.manage')], ['/reminders', 'send', 'Reminders', can('notifications.manage')], ['/users', 'user-cog', 'Staff', can('users.manage')],
        ['/roles', 'shield-check', 'Roles and access', Auth::isSuper()], ['/reports/audit', 'scroll-text', 'Audit trail', can('audit.view') && can('reports.view')],
        ['/backups', 'database-backup', 'Backups', can('backups.manage')], ['/settings', 'settings', 'Settings', can('settings.manage')],
    ],
];
// The most specific matching link is the current one.
$current = '';
foreach ($menu as $links) { foreach ($links as $l) { if ($path === $l[0] || ($l[0] !== '/' && $l[0] !== '/my' && strpos($path . '/', $l[0] . '/') === 0)) { $current = strlen($l[0]) > strlen($current) ? $l[0] : $current; } } }
require __DIR__ . '/head.php' ?>
<body data-base="<?= e(rtrim(url('/'), '/')) ?>" data-csrf="<?= e(Csrf::token()) ?>" data-timeout="<?= max(5, Settings::int('session_timeout', 20)) ?>" data-currency="<?= e(Settings::get('currency_symbol')) ?>">
<a class="skip" href="#content">Skip to content</a>
<div class="progress"></div>
<div class="shell">
  <aside class="side" aria-label="Main menu">
    <a class="brand" href="<?= url('/') ?>"><img src="<?= Settings::get('org_logo') ? e(url('/logo')) : asset('img/logo.svg') ?>" alt=""><span><?= e(Settings::get('org_name')) ?></span></a>
    <nav>
      <?php foreach ($menu as $heading => $links): $links = array_filter($links, static fn ($l) => $l[3]); if (!$links) continue ?>
        <h2><?= e($heading) ?></h2>
        <?php foreach ($links as $l): ?><a class="link" href="<?= url($l[0]) ?>" title="<?= e($l[2]) ?>"<?= $current === $l[0] ? ' aria-current="page"' : '' ?>><?= icon($l[1]) ?><span><?= e($l[2]) ?></span><?php if (!empty($l[4])): ?><span class="count" title="Waiting"><?= (int) $l[4] ?></span><?php endif ?></a>
      <?php endforeach; endforeach ?>
      <?php if (Auth::isMember() && is_file(BASE_PATH . '/public/assets/docs/member-handbook.pdf')): ?><h2>Help</h2><a class="link" href="<?= asset('docs/member-handbook.pdf') ?>" target="_blank" rel="noopener" title="Handbook"><?= icon('book-open') ?><span>Handbook (PDF)</span></a><?php endif ?>
    </nav>
  </aside>
  <div class="scrim" data-act="side"></div>
  <div class="main">
    <header class="top">
      <button class="icon-btn" data-act="side" aria-label="Open or close the menu"><?= icon('menu') ?></button>
      <?php if (can('members.view')): ?>
      <form class="quick" action="<?= url('/members') ?>" role="search"><?= icon('search') ?><input type="search" name="q" placeholder="Find a member" aria-label="Find a member by name, ID or phone"></form>
      <?php endif ?>
      <span class="grow"></span>
      <button class="icon-btn" data-act="theme" aria-label="Switch between light and dark"><?= icon('moon') ?></button>
      <details class="menu" id="bell">
        <summary class="icon-btn" aria-label="Notifications"><?= icon('bell') ?><?php if ($inbox['unread']): ?><span class="pip"><?= $inbox['unread'] > 99 ? '99+' : $inbox['unread'] ?></span><?php endif ?></summary>
        <div class="menu-panel">
          <header><h2>Notifications</h2><a href="<?= url('/notifications') ?>">See all</a></header>
          <?php foreach (array_slice($inbox['items'], 0, 5) as $n): ?><a class="note <?= $n['read_at'] ? '' : 'unread' ?>" href="<?= e(url($n['link'] ?: '/notifications')) ?>"><b><?= e($n['subject']) ?></b><p><?= e(mb_strimwidth($n['body'], 0, 120, '…')) ?></p><small><?= fdatetime($n['created_at']) ?></small></a><?php endforeach ?>
          <?php if (!$inbox['items']): ?><div class="empty"><?= icon('bell') ?>No notifications yet.</div><?php endif ?>
        </div>
      </details>
      <details class="menu">
        <summary class="icon-btn" aria-label="Your account"><?= avatar(['full_name' => $user['full_name'], 'photo' => $user['photo'], 'id' => $user['member_id']]) ?></summary>
        <div class="menu-panel narrow">
          <p style="padding:8px 11px"><b><?= e($user['full_name']) ?></b><br><small><?= e($user['role_name']) ?></small></p>
          <a href="<?= url('/account/password') ?>"><?= icon('key-round') ?>Change password</a>
          <form method="post" action="<?= url('/logout') ?>"><?= csrf_field() ?><button><?= icon('log-out') ?>Sign out</button></form>
        </div>
      </details>
    </header>
    <main class="page" id="content"><?php require __DIR__ . '/flash.php' ?><?= $content ?></main>
  </div>
</div>
<dialog id="confirm-dialog"><div class="inner"><h2></h2><p class="muted"></p><div class="actions"><button type="button" class="btn" data-close>Cancel</button><button type="button" class="btn primary" data-yes>Continue</button></div></div></dialog>
<dialog id="idle-dialog"><div class="inner"><h2>Are you still there?</h2><p class="muted">You will be signed out in <b data-left>60</b> seconds to protect member records.</p><div class="actions"><button type="button" class="btn primary" data-stay>Stay signed in</button></div></div></dialog>
<script src="<?= asset('js/app.js') ?>"></script>
<?php foreach ($scripts ?? [] as $s): ?><script src="<?= asset("js/$s.js") ?>"></script><?php endforeach ?>
</body>
</html>
