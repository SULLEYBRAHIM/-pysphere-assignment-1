<?php
/**
 * Every address in the system and who may open it.
 * Third argument: 'public', 'auth', 'member', or a permission slug.
 *
 * @var App\Core\Router $router
 */
use App\Controllers as C;

// Signing in
$router->get('/login', [C\AuthController::class, 'loginForm'], 'public');
$router->post('/login', [C\AuthController::class, 'login'], 'public');
$router->post('/logout', [C\AuthController::class, 'logout'], 'auth');
$router->get('/forgot', [C\AuthController::class, 'forgotForm'], 'public');
$router->post('/forgot', [C\AuthController::class, 'forgot'], 'public');
$router->get('/reset/{token}', [C\AuthController::class, 'resetForm'], 'public');
$router->post('/reset/{token}', [C\AuthController::class, 'reset'], 'public');
$router->get('/setup', [C\SetupController::class, 'form'], 'public');
$router->post('/setup', [C\SetupController::class, 'store'], 'public');
$router->get('/verify/{token}', [C\ReceiptController::class, 'verify'], 'public');
$router->get('/logo', [C\SettingsController::class, 'logo'], 'public');

// Everyone who is signed in
$router->get('/', [C\DashboardController::class, 'index'], 'auth');
$router->get('/account/password', [C\AuthController::class, 'passwordForm'], 'auth');
$router->post('/account/password', [C\AuthController::class, 'password'], 'auth');
$router->post('/keep-alive', [C\AuthController::class, 'keepAlive'], 'auth');
$router->get('/notifications', [C\NotificationController::class, 'inbox'], 'auth');
$router->post('/notifications/read', [C\NotificationController::class, 'read'], 'auth');
$router->get('/photo/{id}', [C\MemberController::class, 'photo'], 'auth');
$router->get('/calendar/{id}/{date}', [C\CalendarController::class, 'day'], 'auth');
$router->get('/statements/{id}', [C\StatementController::class, 'show'], 'auth');
$router->get('/receipts/{id}', [C\ReceiptController::class, 'show'], 'auth');
$router->get('/receipts/{id}/pdf', [C\ReceiptController::class, 'pdf'], 'auth');

// Member portal: always the signed-in member's own records
$router->get('/my', [C\PortalController::class, 'home'], 'member');
$router->get('/my/contributions', [C\PortalController::class, 'contributions'], 'member');
$router->get('/my/calendar', [C\PortalController::class, 'calendar'], 'member');
$router->get('/my/withdrawals', [C\PortalController::class, 'withdrawals'], 'member');
$router->post('/my/withdrawals', [C\PortalController::class, 'requestWithdrawal'], 'member');
$router->post('/my/withdrawals/{id}/cancel', [C\PortalController::class, 'cancelWithdrawal'], 'member');
$router->get('/my/statement', [C\PortalController::class, 'statement'], 'member');
$router->get('/my/profile', [C\PortalController::class, 'profile'], 'member');

// Members
$router->get('/members', [C\MemberController::class, 'index'], 'members.view');
$router->get('/members/search', [C\MemberController::class, 'search'], 'members.view');
$router->get('/members/new', [C\MemberController::class, 'create'], 'members.create');
$router->post('/members', [C\MemberController::class, 'store'], 'members.create');
$router->get('/members/{id}', [C\MemberController::class, 'show'], 'members.view');
$router->get('/members/{id}/edit', [C\MemberController::class, 'edit'], 'members.edit');
$router->post('/members/{id}', [C\MemberController::class, 'update'], 'members.edit');
$router->post('/members/{id}/status', [C\MemberController::class, 'status'], 'members.status');
$router->post('/members/{id}/plan', [C\MemberController::class, 'plan'], 'members.plan');
$router->post('/members/{id}/login', [C\MemberController::class, 'login'], 'members.portal');
$router->post('/members/{id}/charge', [C\MemberController::class, 'charge'], 'charges.create');

// Contributions, transactions, calendar
$router->get('/contributions/new', [C\ContributionController::class, 'create'], 'contributions.create');
$router->post('/contributions/quote', [C\ContributionController::class, 'quote'], 'contributions.create');
$router->post('/contributions', [C\ContributionController::class, 'store'], 'contributions.create');
$router->get('/transactions', [C\TransactionController::class, 'index'], 'transactions.view');
$router->get('/transactions/{id}', [C\TransactionController::class, 'show'], 'transactions.view');
$router->post('/transactions/{id}/approve', [C\TransactionController::class, 'approve'], 'transactions.approve');
$router->post('/transactions/{id}/reject', [C\TransactionController::class, 'reject'], 'transactions.approve');
$router->post('/transactions/{id}/reverse', [C\TransactionController::class, 'reverse'], 'transactions.reverse');
$router->get('/calendar', [C\CalendarController::class, 'index'], 'members.view');

// Withdrawals
$router->get('/withdrawals', [C\WithdrawalController::class, 'index'], 'withdrawals.view');
$router->get('/withdrawals/new', [C\WithdrawalController::class, 'create'], 'withdrawals.create');
$router->post('/withdrawals', [C\WithdrawalController::class, 'store'], 'withdrawals.create');
$router->get('/withdrawals/{id}', [C\WithdrawalController::class, 'show'], 'withdrawals.view');
$router->post('/withdrawals/{id}/approve', [C\WithdrawalController::class, 'approve'], 'withdrawals.approve');
$router->post('/withdrawals/{id}/reject', [C\WithdrawalController::class, 'reject'], 'withdrawals.approve');
$router->post('/withdrawals/{id}/complete', [C\WithdrawalController::class, 'complete'], 'withdrawals.approve');

// Reports
$router->get('/reports', [C\ReportController::class, 'index'], 'reports.view');
$router->post('/reports/reconciliation', [C\ReportController::class, 'reconcile'], 'reconciliation.manage');
$router->get('/reports/{slug}', [C\ReportController::class, 'show'], 'reports.view');

// Administration
$router->get('/plans', [C\PlanController::class, 'index'], 'plans.manage');
$router->post('/plans', [C\PlanController::class, 'store'], 'plans.manage');
$router->get('/plans/{id}', [C\PlanController::class, 'show'], 'plans.manage');
$router->post('/plans/{id}', [C\PlanController::class, 'update'], 'plans.manage');
$router->post('/plans/{id}/rate', [C\PlanController::class, 'rate'], 'plans.manage');
$router->post('/plans/{id}/default', [C\PlanController::class, 'makeDefault'], 'plans.manage');
$router->post('/plans/{id}/status', [C\PlanController::class, 'status'], 'plans.manage');
$router->get('/reminders', [C\NotificationController::class, 'manage'], 'notifications.manage');
$router->post('/reminders/run', [C\NotificationController::class, 'run'], 'notifications.manage');
$router->post('/reminders/retry', [C\NotificationController::class, 'retry'], 'notifications.manage');
$router->post('/reminders/schedule', [C\NotificationController::class, 'schedule'], 'notifications.manage');
$router->get('/reminders/templates/{id}', [C\NotificationController::class, 'template'], 'notifications.manage');
$router->post('/reminders/templates/{id}', [C\NotificationController::class, 'saveTemplate'], 'notifications.manage');
$router->get('/users', [C\UserController::class, 'index'], 'users.manage');
$router->get('/users/new', [C\UserController::class, 'create'], 'users.manage');
$router->post('/users', [C\UserController::class, 'store'], 'users.manage');
$router->get('/users/{id}', [C\UserController::class, 'edit'], 'users.manage');
$router->post('/users/{id}', [C\UserController::class, 'update'], 'users.manage');
$router->post('/users/{id}/status', [C\UserController::class, 'status'], 'users.manage');
$router->post('/users/{id}/password', [C\UserController::class, 'password'], 'users.manage');
$router->get('/roles', [C\UserController::class, 'roles'], 'users.manage');
$router->post('/roles', [C\UserController::class, 'saveRoles'], 'users.manage');
$router->get('/settings', [C\SettingsController::class, 'index'], 'settings.manage');
$router->post('/settings/test', [C\SettingsController::class, 'test'], 'settings.manage');
$router->post('/settings/days', [C\SettingsController::class, 'days'], 'settings.manage');
$router->post('/settings/holidays', [C\SettingsController::class, 'addHoliday'], 'settings.manage');
$router->post('/settings/holidays/{id}/delete', [C\SettingsController::class, 'removeHoliday'], 'settings.manage');
$router->post('/settings/{section}', [C\SettingsController::class, 'save'], 'settings.manage');
$router->get('/backups', [C\BackupController::class, 'index'], 'backups.manage');
$router->post('/backups', [C\BackupController::class, 'create'], 'backups.manage');
$router->get('/backups/{name}', [C\BackupController::class, 'download'], 'backups.manage');
$router->post('/backups/{name}/restore', [C\BackupController::class, 'restore'], 'backups.manage');
$router->post('/backups/{name}/delete', [C\BackupController::class, 'delete'], 'backups.manage');
