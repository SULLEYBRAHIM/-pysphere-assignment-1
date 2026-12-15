<?php
declare(strict_types=1);

/*
 * Route table: route => [HTTP method, controller, action, permission].
 * Permission is a key from Permissions::MATRIX, or:
 *   'guest'  - only when signed out (login page)
 *   'public' - anyone (setup wizard guards itself)
 *   'auth'   - any signed-in user
 */

use Ayu\Controllers as C;

return [
    // Setup and authentication
    'setup'                    => ['GET',  C\SetupController::class, 'show', 'public'],
    'setup/run'                => ['POST', C\SetupController::class, 'run', 'public'],
    'login'                    => ['GET',  C\AuthController::class, 'showLogin', 'guest'],
    'login/submit'             => ['POST', C\AuthController::class, 'login', 'guest'],
    'logout'                   => ['POST', C\AuthController::class, 'logout', 'auth'],
    'account/password'         => ['GET',  C\AuthController::class, 'showPassword', 'auth'],
    'account/password/update'  => ['POST', C\AuthController::class, 'updatePassword', 'auth'],

    'dashboard'                => ['GET',  C\DashboardController::class, 'index', 'dashboard.view'],
    'portal'                   => ['GET',  C\PortalController::class, 'index', 'portal.view'],
    'portal/receipt'           => ['GET',  C\PortalController::class, 'receipt', 'portal.view'],

    // Members and households
    'members'                  => ['GET',  C\MemberController::class, 'index', 'members.view'],
    'members/export'           => ['GET',  C\MemberController::class, 'export', 'members.view'],
    'members/create'           => ['GET',  C\MemberController::class, 'create', 'members.manage'],
    'members/store'            => ['POST', C\MemberController::class, 'store', 'members.manage'],
    'members/show'             => ['GET',  C\MemberController::class, 'show', 'members.view'],
    'members/edit'             => ['GET',  C\MemberController::class, 'edit', 'members.manage'],
    'members/update'           => ['POST', C\MemberController::class, 'update', 'members.manage'],
    'households'               => ['GET',  C\HouseholdController::class, 'index', 'households.view'],
    'households/show'          => ['GET',  C\HouseholdController::class, 'show', 'households.view'],
    'households/store'         => ['POST', C\HouseholdController::class, 'store', 'households.manage'],
    'households/update'        => ['POST', C\HouseholdController::class, 'update', 'households.manage'],
    'households/link'          => ['POST', C\HouseholdController::class, 'link', 'households.manage'],
    'households/unlink'        => ['POST', C\HouseholdController::class, 'unlink', 'households.manage'],

    // Contributions
    'campaigns'                => ['GET',  C\CampaignController::class, 'index', 'campaigns.view'],
    'campaigns/store'          => ['POST', C\CampaignController::class, 'store', 'campaigns.manage'],
    'campaigns/show'           => ['GET',  C\CampaignController::class, 'show', 'campaigns.view'],
    'campaigns/status'         => ['POST', C\CampaignController::class, 'status', 'campaigns.manage'],
    'campaigns/sync'           => ['POST', C\CampaignController::class, 'sync', 'campaigns.manage'],
    'obligations/waive'        => ['POST', C\CampaignController::class, 'waive', 'obligations.waive'],
    'payments'                 => ['GET',  C\PaymentController::class, 'index', 'payments.view'],
    'payments/export'          => ['GET',  C\PaymentController::class, 'export', 'payments.view'],
    'payments/create'          => ['GET',  C\PaymentController::class, 'create', 'payments.record'],
    'payments/store'           => ['POST', C\PaymentController::class, 'store', 'payments.record'],
    'payments/confirm'         => ['POST', C\PaymentController::class, 'confirm', 'payments.review'],
    'payments/reject'          => ['POST', C\PaymentController::class, 'reject', 'payments.review'],
    'payments/receipt'         => ['GET',  C\PaymentController::class, 'receipt', 'payments.view'],
    'reversals'                => ['GET',  C\ReversalController::class, 'index', 'reversals.view'],
    'reversals/store'          => ['POST', C\ReversalController::class, 'store', 'reversals.request'],
    'reversals/review'         => ['POST', C\ReversalController::class, 'review', 'reversals.review'],

    // Spending, banking, accounts
    'expenses'                 => ['GET',  C\ExpenseController::class, 'index', 'expenses.view'],
    'expenses/show'            => ['GET',  C\ExpenseController::class, 'show', 'expenses.view'],
    'expenses/store'           => ['POST', C\ExpenseController::class, 'store', 'expenses.request'],
    'expenses/decide'          => ['POST', C\ExpenseController::class, 'decide', 'expenses.approve'],
    'expenses/pay'             => ['POST', C\ExpenseController::class, 'pay', 'expenses.pay'],
    'expenses/cancel'          => ['POST', C\ExpenseController::class, 'cancel', 'expenses.request'],
    'expenses/voucher'         => ['GET',  C\ExpenseController::class, 'voucher', 'expenses.view'],
    'banking'                  => ['GET',  C\BankingController::class, 'index', 'banking.view'],
    'banking/account'          => ['GET',  C\BankingController::class, 'account', 'banking.view'],
    'banking/accounts/store'   => ['POST', C\BankingController::class, 'storeAccount', 'banking.manage'],
    'banking/transactions/store' => ['POST', C\BankingController::class, 'storeTransaction', 'banking.manage'],
    'banking/import'           => ['POST', C\BankingController::class, 'import', 'banking.manage'],
    'banking/match'            => ['POST', C\BankingController::class, 'match', 'banking.manage'],
    'banking/unmatch'          => ['POST', C\BankingController::class, 'unmatch', 'banking.manage'],
    'ledger'                   => ['GET',  C\LedgerController::class, 'index', 'ledger.view'],
    'ledger/entry'             => ['GET',  C\LedgerController::class, 'entry', 'ledger.view'],
    'reports'                  => ['GET',  C\ReportController::class, 'index', 'reports.view'],
    'reports/view'             => ['GET',  C\ReportController::class, 'show', 'reports.view'],

    // Union life
    'meetings'                 => ['GET',  C\MeetingController::class, 'index', 'meetings.view'],
    'meetings/show'            => ['GET',  C\MeetingController::class, 'show', 'meetings.view'],
    'meetings/store'           => ['POST', C\MeetingController::class, 'store', 'meetings.manage'],
    'meetings/update'          => ['POST', C\MeetingController::class, 'update', 'meetings.manage'],
    'meetings/attendance'      => ['POST', C\MeetingController::class, 'attendance', 'meetings.manage'],
    'welfare'                  => ['GET',  C\WelfareController::class, 'index', 'welfare.view'],
    'welfare/store'            => ['POST', C\WelfareController::class, 'store', 'welfare.manage'],
    'announcements'            => ['GET',  C\AnnouncementController::class, 'index', 'announcements.view'],
    'announcements/store'      => ['POST', C\AnnouncementController::class, 'store', 'announcements.manage'],
    'announcements/delete'     => ['POST', C\AnnouncementController::class, 'delete', 'announcements.manage'],
    'assets'                   => ['GET',  C\AssetController::class, 'index', 'assets.view'],
    'assets/store'             => ['POST', C\AssetController::class, 'store', 'assets.manage'],
    'assets/update'            => ['POST', C\AssetController::class, 'update', 'assets.manage'],
    'documents'                => ['GET',  C\DocumentController::class, 'index', 'documents.view'],
    'documents/store'          => ['POST', C\DocumentController::class, 'store', 'documents.manage'],
    'documents/download'       => ['GET',  C\DocumentController::class, 'download', 'documents.view'],
    'documents/delete'         => ['POST', C\DocumentController::class, 'delete', 'documents.manage'],
    'elections'                => ['GET',  C\ElectionController::class, 'index', 'elections.view'],
    'elections/store'          => ['POST', C\ElectionController::class, 'store', 'elections.manage'],
    'elections/terms/store'    => ['POST', C\ElectionController::class, 'storeTerm', 'elections.manage'],

    // Administration
    'users'                    => ['GET',  C\UserController::class, 'index', 'users.manage'],
    'users/store'              => ['POST', C\UserController::class, 'store', 'users.manage'],
    'users/update'             => ['POST', C\UserController::class, 'update', 'users.manage'],
    'users/reset'              => ['POST', C\UserController::class, 'reset', 'users.manage'],
    'users/toggle'             => ['POST', C\UserController::class, 'toggle', 'users.manage'],
    'users/unlock'             => ['POST', C\UserController::class, 'unlock', 'users.manage'],
    'settings'                 => ['GET',  C\SettingsController::class, 'index', 'settings.manage'],
    'settings/update'          => ['POST', C\SettingsController::class, 'update', 'settings.manage'],
    'settings/rates/store'     => ['POST', C\SettingsController::class, 'storeRate', 'settings.manage'],
    'audit'                    => ['GET',  C\AuditController::class, 'index', 'audit.view'],
];
