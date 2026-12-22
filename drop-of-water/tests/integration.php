<?php
/**
 * Runs the services against a throw-away database (drop_of_water_test), which
 * is created from the installation SQL and dropped at the end.
 *   php tests/integration.php
 */
declare(strict_types=1);

putenv('DOW_DB_NAME=' . (getenv('DOW_TEST_DB') ?: 'drop_of_water_test'));
require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/lib.php';

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Config;
use App\Core\Database as DB;
use App\Core\Dates;
use App\Core\Money;
use App\Core\Settings;
use App\Models\Member;
use App\Models\Transaction;
use App\Services\BackupService;
use App\Services\CalendarService;
use App\Services\ContributionService;
use App\Services\MemberLedger;
use App\Services\MemberService;
use App\Services\NotificationService;
use App\Services\PlanService;
use App\Services\ReminderService;
use App\Services\ReportService;
use App\Services\StatementService;
use App\Services\UserService;
use App\Services\WithdrawalService;

$name = Config::get('db_name');
if (strpos($name, 'test') === false) {
    exit("Refusing to run: the test database name must contain 'test'.\n");
}
$server = new PDO(sprintf('mysql:host=%s;port=%d;charset=utf8mb4', Config::get('db_host'), Config::get('db_port')), Config::get('db_user'), Config::get('db_password'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$name`");
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
register_shutdown_function(static function () use ($server, $name) {
    if (getmypid() === $GLOBALS['main_pid']) {
        $server->exec("DROP DATABASE IF EXISTS `$name`");
    }
});
$GLOBALS['main_pid'] = getmypid();
$sql = explode('-- @@SCHEMA-START', file_get_contents(BASE_PATH . '/database/drop_of_water_db.sql'), 2)[1];
$sql = preg_replace('/^.*\R/', '', $sql, 1);
foreach (preg_split('/;\s*$/m', $sql) as $statement) {
    if (trim((string) preg_replace('/^--.*$/m', '', $statement)) !== '') {
        DB::pdo()->exec($statement);
    }
}

function actor(int $id): void
{
    Auth::become(DB::one('SELECT u.*, r.slug AS role, m.id AS member_id FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN members m ON m.user_id=u.id WHERE u.id=?', [$id]));
}
function staff(string $username, int $role): int
{
    return DB::insert('users', ['role_id' => $role, 'username' => $username, 'full_name' => ucfirst($username), 'password_hash' => password_hash('Password123', PASSWORD_DEFAULT), 'created_at' => Clock::now()]);
}
function member(string $name, array $extra = []): int
{
    static $n = 0;
    $n++;
    return MemberService::register($extra + ['full_name' => $name, 'gender' => 'Male', 'date_of_birth' => '1990-01-01', 'phone' => sprintf('+23324%07d', $n), 'email' => null, 'address' => 'Accra', 'occupation' => '', 'next_of_kin' => 'Kin', 'next_of_kin_contact' => '+233200000000',
        'collector_id' => 2, 'registration_date' => Clock::today(), 'plan_id' => 1, 'daily_amount' => 0, 'start_mode' => 'fixed', 'start_date' => Clock::today()])['id'];
}
function give(int $member, int $amount, array $extra = []): int
{
    return ContributionService::record($extra + ['member_id' => $member, 'amount' => $amount, 'method_id' => 1, 'once' => bin2hex(random_bytes(16)), 'confirm_duplicate' => true]);
}
function account(int $member): array
{
    return DB::one('SELECT * FROM member_accounts WHERE member_id=?', [$member]);
}
/** Everything that must always be true of an account, whatever has happened to it. */
function sound(int $member): string
{
    $a = account($member);
    $sum = static fn (string $sql) => Money::minor(DB::value($sql, [$member]));
    $deposits = $sum("SELECT SUM(amount) FROM transactions WHERE member_id=? AND type='contribution' AND status='approved'");
    $active = $sum("SELECT SUM(amount) FROM contribution_allocations WHERE member_id=? AND status='active'");
    $daily = $sum("SELECT SUM(amount) FROM daily_contribution_records WHERE member_id=? AND status='paid'");
    $problems = [];
    if ($deposits !== Money::minor($a['total_deposits'])) $problems[] = 'deposits differ from the ledger';
    if ($deposits !== $active + Money::minor($a['unapplied_credit'])) $problems[] = 'deposits <> paid days + credit';
    if ($active !== $daily) $problems[] = 'allocations <> daily records';
    if (Money::minor($a['balance']) !== $deposits - $sum("SELECT SUM(amount) FROM transactions WHERE member_id=? AND type='withdrawal' AND status='approved'") - $sum("SELECT SUM(amount) FROM transactions WHERE member_id=? AND type='charge' AND status='approved'")) $problems[] = 'balance formula';
    if (DB::value("SELECT 1 FROM contribution_allocations WHERE member_id=? AND status='active' GROUP BY contribution_date HAVING COUNT(*)>1 LIMIT 1", [$member])) $problems[] = 'a day was paid twice';
    if ($sum("SELECT balance_after FROM contribution_credits WHERE member_id=? ORDER BY id DESC LIMIT 1") !== Money::minor($a['unapplied_credit'])) $problems[] = 'credit ledger';
    if ($a['contribution_start_date']) {
        $p = App\Services\CoverageEngine::position($a['contribution_start_date'], MemberLedger::paidDates($member), MemberLedger::calendar($member));
        if ([$p['expiry'], $p['next']] !== [$a['covered_until'], $a['next_payment_date']]) $problems[] = 'cached dates';
        if ($p['next'] !== null && $p['expiry'] !== DB::value("SELECT MAX(contribution_date) FROM daily_contribution_records WHERE member_id=? AND status='paid'", [$member])) $problems[] = 'gap in cover';
    }
    return implode(', ', $problems);
}

Clock::freeze('2026-12-21 09:00:00');
$admin = staff('admin', 1);
$collector = staff('collector', 3);
$manager = staff('manager', 2);
actor($admin);

section('Registration');
$ama = member('Ibrahim Example');
same('DOW-2026-0001', Member::find($ama)['member_no'], 'First member number');
same('DOW-2026-0002', Member::find(member('Second'))['member_no'], 'Numbers run on');
refused('already belongs', static fn () => member('Clone', ['phone' => '+233240000001']), 'One phone number, one member');
same('DOW-2026-0003', Member::find(member('Third'))['member_no'], 'A refused registration does not burn a number');

section('Recording: the specification example, end to end');
$t = Transaction::find(give($ama, 5000));
same(['approved', 5, '10.00', null, '2026-12-25', '2026-12-26', '0.00'], [$t['status'], (int) $t['days_covered'], $t['daily_rate'], $t['previous_expiry'], $t['new_expiry'], $t['next_payment_date'], $t['remaining_credit']], 'GH₵50 on 21 December');
same(5, (int) DB::value("SELECT COUNT(*) FROM daily_contribution_records WHERE member_id=? AND status='paid'", [$ama]), 'Five daily records written automatically');
same(true, $t['receipt_id'] !== null, 'A receipt is issued');
Clock::freeze('2026-12-23 09:00:00');
$t2 = Transaction::find(give($ama, 3000));
same(['2026-12-25', '2026-12-28', '2026-12-29'], [$t2['previous_expiry'], $t2['new_expiry'], $t2['next_payment_date']], 'Early payment extends from the expiry date');
give($ama, 2500);
give($ama, 500);
same(['2026-12-31', '0.00', '110.00'], [account($ama)['covered_until'], account($ama)['unapplied_credit'], account($ama)['balance']], 'GH₵25 then GH₵5: the credit is used');
same('', sound($ama), 'Account is sound');

section('Duplicate protection');
$once = bin2hex(random_bytes(16));
$first = give($ama, 1000, ['once' => $once]);
same($first, give($ama, 1000, ['once' => $once]), 'The same form twice returns the first transaction');
refused('same amount', static fn () => give($ama, 1000, ['confirm_duplicate' => false]), 'Same amount within ten minutes asks first');
give($ama, 1000, ['method_id' => 2, 'external_reference' => 'MP1']);
refused('already recorded', static fn () => give($ama, 2000, ['method_id' => 2, 'external_reference' => 'MP1']), 'A MoMo reference works once');
refused('reference', static fn () => give($ama, 2000, ['method_id' => 2]), 'Mobile Money needs a reference');
refused('future', static fn () => give($ama, 1000, ['date' => '2026-12-24']), 'No payments dated in the future');

section('Reversal');
$kofi = member('Reversal Case');
$x = give($kofi, 1500);            // 23 Dec + credit 5
$y = give($kofi, 1500);            // 24, 25 Dec, credit used
$z = give($kofi, 2000);            // 26, 27 Dec
same(['2026-12-27', '0.00'], [account($kofi)['covered_until'], account($kofi)['unapplied_credit']], 'Before');
ContributionService::reverse($x, 'Bounced payment');
same(['2026-12-25', '5.00', '35.00'], [account($kofi)['covered_until'], account($kofi)['unapplied_credit'], account($kofi)['balance']], 'Later payments close the gap and the credit is recomputed');
same('', sound($kofi), 'Account is sound after reversal');
same(['reversed', 'approved'], [Transaction::find($x)['status'], Transaction::find($y)['status']], 'Only the chosen payment is reversed');
refused('approved transactions', static fn () => ContributionService::reverse($x, 'Again'), 'Cannot reverse twice');
try {
    DB::run('DELETE FROM transactions WHERE id=?', [$x]);
    same('blocked', 'deleted', 'Transactions cannot be deleted');
} catch (PDOException $e) {
    same(true, strpos($e->getMessage(), 'cannot be deleted') !== false, 'Transactions cannot be deleted');
}
foreach (['UPDATE audit_logs SET description=1', 'DELETE FROM audit_logs'] as $attack) {
    try {
        DB::run($attack);
        same('blocked', 'allowed', $attack);
    } catch (PDOException $e) {
        same(true, strpos($e->getMessage(), 'audit trail') !== false, $attack);
    }
}

section('Rate changes keep history');
$esi = member('Rate Case');
give($esi, 5000); // 23-27 Dec at 10
same(true, PlanService::changeRate(1, 2000, '2026-12-25') > 0, 'New plan amount from 25 December');
$r = Transaction::find(give($esi, 4000));
same([2, '2026-12-29'], [(int) $r['days_covered'], $r['new_expiry']], 'New days cost GH₵20');
same('10.00', DB::value("SELECT amount FROM daily_contribution_records WHERE member_id=? AND contribution_date='2026-12-26'", [$esi]), 'A day paid at GH₵10 stays at GH₵10');
refused('today or later', static fn () => PlanService::changeRate(1, 3000, '2026-12-20'), 'Rates cannot be back-dated');
$e1 = (int) DB::value("SELECT MIN(transaction_id) FROM contributions WHERE member_id=?", [$esi]);
ContributionService::reverse($e1, 'Test');
same('', sound($esi), 'Sound after reversing across a rate change');
same(['2026-12-25', '0.00'], [account($esi)['covered_until'], account($esi)['unapplied_credit']], 'GH₵40 re-applied: two days at GH₵10 and one at GH₵20');
$own = member('Own Rate', ['plan_id' => null, 'daily_amount' => 700]);
PlanService::changeRate(1, 1000, '2026-12-26');
same('7.00', PlanService::current($own)['now']['daily_amount'], 'An individual amount is not touched by plan changes');

section('Arrears and "start with the first payment"');
$late = member('Late Payer');
give($late, 1000);
$lazy = member('Starts Later', ['start_mode' => 'first_payment']);
Clock::freeze('2027-01-02 09:00:00');
same([9, 9900 + 100], [MemberLedger::outstanding([$late])[$late]['days'], MemberLedger::outstanding([$late])[$late]['amount']], '24 Dec to 1 Jan is nine days: 10 + 20 + 7 x 10');
same(0, MemberLedger::outstanding([$lazy])[$lazy]['days'], 'Nothing is owed before the first payment');
$r = Transaction::find(give($late, 3000));
same(['2026-12-25', 7], [$r['new_expiry'], MemberLedger::outstanding([$late])[$late]['days']], 'Oldest unpaid days first');
same([7, 7000], [(static fn ($q) => $q['arrears_days'])($q = ContributionService::quote($late, ['type' => 'arrears'])), $q['arrears_amount']], 'Arrears quote');
same(8000, $q['amount'], 'Clearing arrears brings the member up to today');
same('2027-01-02', Transaction::find(give($lazy, 1000))['new_expiry'], 'Cover starts on the first payment date');
$only = (int) DB::value('SELECT MAX(id) FROM transactions');
ContributionService::reverse($only, 'Test');
same(null, account($lazy)['contribution_start_date'], 'Reversing the only payment clears the start date');

section('Period quotes');
$q = member('Quote Case');
same([30000 + 1000, '2027-02-01'], [($m = ContributionService::quote($q, ['type' => 'months', 'quantity' => 1]))['amount'], $m['new_expiry']], 'One month from 2 January');
same([14, 14000], [($m = ContributionService::quote($q, ['type' => 'weeks', 'quantity' => 2]))['days'], $m['amount']], 'Two weeks');
give($q, 500);
same(6500, ContributionService::quote($q, ['type' => 'weeks', 'quantity' => 1])['amount'], 'Credit on hand reduces the amount to pay');
refused('on or after', static fn () => ContributionService::quote($q, ['type' => 'until', 'until' => '2026-01-01']), 'An end date in the past is refused');

section('Suspension');
$pause = member('Pause Case');
give($pause, 2000); // 2, 3 Jan
Clock::freeze('2027-01-06 09:00:00');
MemberService::changeStatus($pause, 'Suspended', 'Travelling');
refused('Suspended', static fn () => give($pause, 1000), 'No contributions while suspended');
Clock::freeze('2027-01-16 09:00:00');
MemberService::changeStatus($pause, 'Active', 'Back');
same(2, MemberLedger::outstanding([$pause])[$pause]['days'], 'Only 4 and 5 January are owed, not the ten suspended days');
same('2027-01-16', Transaction::find(give($pause, 3000))['new_expiry'], 'Payment skips the suspended days');
same('', sound($pause), 'Sound after suspension');
same(['paid', 'none', 'expires', 'none'], array_values(array_intersect_key(CalendarService::month(Member::find($pause), '2027-01'), array_flip(['2027-01-05', '2027-01-10', '2027-01-16', '2027-01-17']))), 'Calendar colours');
refused('Pay out', static fn () => MemberService::changeStatus($pause, 'Closed', 'Done'), 'An account with money cannot be closed');

section('Approval');
Settings::set('approval_mode', 'non_cash');
actor($collector);
$p = give($q, 1000, ['method_id' => 2, 'external_reference' => 'WAIT']);
same(['pending', '5.00'], [Transaction::find($p)['status'], account($q)['balance']], 'Mobile Money from a collector waits and changes nothing');
actor($manager);
ContributionService::approve($p);
same(['approved', '15.00'], [Transaction::find($p)['status'], account($q)['balance']], 'Approval posts it');
refused('no longer waiting', static fn () => ContributionService::approve($p), 'Approved once only');
actor($admin);

section('Withdrawals');
$w = member('Withdrawal Case');
give($w, 30000);
$expiry = account($w)['covered_until'];
$ask = static fn (int $amount, string $type = 'partial') => WithdrawalService::request(['member_id' => $w, 'type' => $type, 'amount' => $amount, 'method_id' => 1, 'details' => '', 'reason' => '']);
refused('available balance', static fn () => $ask(30001), 'Cannot ask for more than the balance');
refused('smallest', static fn () => $ask(100), 'Minimum withdrawal');
$one = $ask(20000);
refused('open withdrawal', static fn () => $ask(5000), 'One open request at a time');
WithdrawalService::approve($one, '');
same(10000, WithdrawalService::available($w), 'Approved money is reserved');
refused('withdrawn or is reserved', static fn () => ContributionService::reverse((int) DB::value('SELECT MAX(id) FROM transactions WHERE member_id=?', [$w]), 'x'), 'Cannot reverse a deposit already promised out');
Settings::set('wd_fee_flat', '2.00');
Settings::set('wd_fee_percent', '1.5');
$paid = WithdrawalService::complete($one, '');
same(['195.00', '100.00', $expiry], [Transaction::find($paid)['amount'], account($w)['balance'], account($w)['covered_until']], 'GH₵200 less GH₵5 fee; coverage is untouched');
same('', sound($w), 'Sound after withdrawal');
refused('already been dealt', static fn () => WithdrawalService::complete($one, ''), 'Paid out once only');
WithdrawalService::reverse($paid, 'Wrong member');
same(['300.00', ''], [account($w)['balance'], sound($w)], 'Reversing a withdrawal returns the money and the fee');
Settings::set('wd_fee_flat', '0.00');
Settings::set('wd_fee_percent', '0');
$full = $ask(0, 'full');
WithdrawalService::approve($full, '');
WithdrawalService::complete($full, '');
same('0.00', account($w)['balance'], 'Full withdrawal empties the balance');
MemberService::changeStatus($w, 'Closed', 'Left');
MemberService::changeStatus($w, 'Archived', 'Left');
same('Archived', Member::find($w)['status'], 'Closed, then archived');
$charged = member('Charge Case');
give($charged, 1000);
refused('more than the available', static fn () => WithdrawalService::charge($charged, 1001, 'Card', 'k1'), 'A charge cannot overdraw');
WithdrawalService::charge($charged, 300, 'Passbook', 'k2');
WithdrawalService::charge($charged, 300, 'Passbook', 'k2');
same(['7.00', ''], [account($charged)['balance'], sound($charged)], 'A charge posts once');

give($pause, 5000);
section('Statements and cash');
$s = StatementService::build($w, '2027-01-16', '2027-01-16');
same([0, 0], [$s['opening'], $s['closing']], 'Statement closes at the account balance');
same([50000 + 0, 50000], [$s['in'], $s['out']], 'Deposits 300 + returned 200 against 200 + 300 paid out');
same(['2028-02-01', '2028-02-29'], StatementService::range('monthly', '2028-02-10'), 'Leap-year month');
same(['2026-12-28', '2027-01-03'], StatementService::range('weekly', '2027-01-01'), 'A week over the year end');
foreach (array_keys(ReportService::REPORTS) as $slug) {
    $report = ReportService::build($slug, ['from' => '2026-01-01', 'to' => '2027-12-31', 'member' => 0, 'collector' => 0, 'method' => 0, 'status' => '']);
    same(true, count(ReportService::format($report)['rows']) > 0 && strncmp(ReportService::pdf($report), '%PDF', 4) === 0, "Report: $slug");
}
$bal = ReportService::build('balances', ['from' => '', 'to' => '', 'member' => 0, 'collector' => 0, 'method' => 0, 'status' => '']);
same(Money::decimal(Money::minor(DB::value("SELECT SUM(a.balance) FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE m.status<>'Archived'"))), $bal['totals']['balance'], 'Balance report total');

section('Reminders');
Clock::freeze('2027-02-10 08:00:00');
$ib = member('Ibrahim Alhassan');
give($ib, 3000); // 10-12 Feb
$count = static fn (string $event) => (int) DB::value('SELECT COUNT(*) FROM notifications WHERE member_id=? AND event_key=?', [$ib, $event]);
foreach (['2027-02-11' => 'expiring_tomorrow', '2027-02-12' => 'expiring_today', '2027-02-13' => 'payment_due', '2027-02-14' => 'overdue'] as $day => $event) {
    Clock::freeze("$day 06:00:00");
    ReminderService::run();
    same(0, $count($event), "$event waits for the reminder hour");
    Clock::freeze("$day 08:00:00");
    ReminderService::run();
    ReminderService::run();
    same(1, $count($event), "$event is sent once however often the task runs");
}
same('Dear Ibrahim, your DROP OF WATER savings contribution expires today, 12 February 2027. Your next contribution is expected on 13 February 2027. Thank you for saving with us.', DB::value("SELECT body FROM notifications WHERE member_id=? AND event_key='expiring_today'", [$ib]), 'Wording matches the specification');
Clock::freeze('2027-02-16 08:00:00');
ReminderService::run();
same(1, $count('overdue'), 'No repeat before three days');
Clock::freeze('2027-02-17 08:00:00');
ReminderService::run();
same(2, $count('overdue'), 'A repeat on the third day');
Settings::set('sms_enabled', '1');
give($ib, 1000);
$sent = NotificationService::deliver();
same([1, 0, 0], [$sent['sent'], $sent['failed'], NotificationService::deliver()['sent']], 'An SMS is delivered once (test provider)');
Settings::set('sms_enabled', '0');

section('Contribution days policy');
PlanService::changePolicy([1, 2, 3, 4, 5, 6], true, '2027-03-01');
$sun = member('Weekday Case', ['start_date' => '2027-03-05']);
same('2027-03-08', Transaction::find(give($sun, 3000))['new_expiry'], 'Friday, Saturday, Monday: Sunday 7 March does not count');
PlanService::changePolicy([1, 2, 3, 4, 5, 6, 7], true, '2027-03-01');

section('Sign-in limits');
for ($i = 0; $i < 5; $i++) {
    refused('not correct', static fn () => UserService::attempt('manager', 'wrong'), 'Wrong password ' . ($i + 1));
}
refused('Too many', static fn () => UserService::attempt('manager', 'Password123'), 'Locked after five failures, even with the right password');
actor($admin);

section('400 random operations keep every account sound');
mt_srand(7);
Clock::freeze('2027-04-01 09:00:00');
$crowd = [member('R1'), member('R2', ['plan_id' => null, 'daily_amount' => 333]), member('R3', ['start_mode' => 'first_payment'])];
$broken = [];
for ($i = 0; $i < 400 && !$broken; $i++) {
    if ($i % 8 === 0) {
        Clock::freeze(Clock::shift('+1 day'));
    }
    $who = $crowd[mt_rand(0, 2)];
    $did = mt_rand(1, 20);
    try {
        if ($did <= 11) {
            give($who, mt_rand(1, 6000));
        } elseif ($did <= 14) {
            $tx = DB::column("SELECT id FROM transactions WHERE member_id=? AND type='contribution' AND status='approved'", [$who]);
            $tx && ContributionService::reverse((int) $tx[array_rand($tx)], 'Random');
        } elseif ($did === 15) {
            PlanService::assign($who, null, mt_rand(100, 2000), Dates::add(Clock::today(), mt_rand(0, 9)), 'Random');
        } elseif ($did === 16) {
            $rq = WithdrawalService::request(['member_id' => $who, 'type' => 'partial', 'amount' => mt_rand(2000, 5000), 'method_id' => 1, 'details' => '', 'reason' => '']);
            WithdrawalService::approve($rq, '');
            WithdrawalService::complete($rq, '');
        } elseif ($did === 17) {
            $tx = DB::column("SELECT id FROM transactions WHERE member_id=? AND type='withdrawal' AND status='approved'", [$who]);
            $tx && WithdrawalService::reverse((int) $tx[array_rand($tx)], 'Random');
        } elseif ($did === 18) {
            MemberService::changeStatus($who, Member::find($who)['status'] === 'Active' ? 'Suspended' : 'Active', 'Random');
        }
    } catch (App\Core\RuleException $e) {
        // Refusals are fine; the account must be sound either way.
    }
    $problem = sound($who);
    if ($problem !== '') {
        $broken[] = "step $i, action $did: $problem";
    }
}
same([], $broken, 'Ledger, allocations, credit, balance and dates always agree');

section('Two collectors at the same moment');
if (function_exists('pcntl_fork')) {
    $busy = member('Busy Case');
    DB::disconnect();
    Settings::forget();
    $children = [];
    for ($c = 0; $c < 6; $c++) {
        if (($pid = pcntl_fork()) === 0) {
            actor($admin);
            for ($i = 0; $i < 5; $i++) {
                try {
                    give($busy, 1000);
                } catch (Throwable $e) {
                    file_put_contents(sys_get_temp_dir() . '/dow-race.txt', $e->getMessage() . "\n", FILE_APPEND);
                }
            }
            posix_kill(getmypid(), SIGKILL); // skip shutdown handlers in the child
        }
        $children[] = $pid;
    }
    foreach ($children as $pid) {
        pcntl_waitpid($pid, $status);
    }
    same(false, is_file(sys_get_temp_dir() . '/dow-race.txt') ? file_get_contents(sys_get_temp_dir() . '/dow-race.txt') : false, 'No errors or deadlocks');
    @unlink(sys_get_temp_dir() . '/dow-race.txt');
    same(['300.00', '', 30], [account($busy)['balance'], sound($busy), (int) DB::value("SELECT COUNT(*) FROM daily_contribution_records WHERE member_id=? AND status='paid'", [$busy])], '30 parallel payments make 30 different days');
} else {
    echo "  skipped: this PHP has no pcntl (normal on Windows)\n";
}

section('Backup and restore');
$before = DB::value('SELECT COUNT(*) FROM transactions');
DB::insert('public_holidays', ['holiday_date' => '2027-12-25', 'name' => "Quote's \\ back\nslash; ₵ 'x'"]);
$file = BackupService::create();
$made = [$file];
give($ama, 1000);
DB::run('DELETE FROM public_holidays');
$made[] = BackupService::restore($file);
same($before, DB::value('SELECT COUNT(*) FROM transactions'), 'The later payment is gone after restoring');
same("Quote's \\ back\nslash; ₵ 'x'", DB::value('SELECT name FROM public_holidays'), 'Awkward text survives');
same(3, (int) DB::value('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()'), 'Protective triggers are restored');
$path = BackupService::folder() . $file;
file_put_contents($path, gzencode(gzdecode(file_get_contents($path)) . "DROP TABLE users;\n"));
refused('damaged', static fn () => BackupService::restore($file), 'A tampered file is refused');
foreach (array_unique($made) as $f) {
    @unlink(BackupService::folder() . $f);
}
finish();
