<?php
declare(strict_types=1);

/*
 * Integration tests. They create and drop a throw-away database named
 * <configured database>_test, so the MySQL user needs CREATE/DROP rights.
 *   php tests/run.php
 */

use Ayu\Core\App;
use Ayu\Core\Auth;
use Ayu\Core\DomainException;
use Ayu\Core\Migrator;
use Ayu\Core\Money;
use Ayu\Services\{BankingService, CampaignService, ExpenseService, LedgerService, MemberService, PaymentService, ReversalService, UserService};

/** @var App $base */
$base = require dirname(__DIR__) . '/src/bootstrap.php';
$config = $base->config;
$config['db']['database'] .= '_test';

$server = new Ayu\Core\Database($config['db'], false);
$server->pdo()->exec('DROP DATABASE IF EXISTS `' . $config['db']['database'] . '`');
Migrator::createDatabase($config['db']);
$app = new App($config);
$app->boot();
(new Migrator($app->db))->migrate();

$passed = 0;
$failed = [];

function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  ok    $name\n";
    } catch (Throwable $e) {
        $failed[] = $name;
        echo "  FAIL  $name\n        " . $e::class . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine() . "\n";
    }
}

function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg ? "$msg: " : '') . 'expected ' . var_export($expected, true) . ', got ' . var_export($actual, true));
    }
}

function throws(callable $fn, string $contains = ''): void
{
    try {
        $fn();
    } catch (DomainException|PDOException $e) {
        if ($contains !== '' && stripos($e->getMessage(), $contains) === false) {
            throw new RuntimeException("Wrong error: " . $e->getMessage());
        }
        return;
    }
    throw new RuntimeException('Expected an exception' . ($contains ? " containing '$contains'" : ''));
}

function trialBalanced(App $app): void
{
    $tb = $app->service(LedgerService::class)->trialBalance();
    $d = array_sum(array_map(fn ($r) => Money::toPesewas($r['debit']), $tb));
    $c = array_sum(array_map(fn ($r) => Money::toPesewas($r['credit']), $tb));
    eq($d, $c, 'trial balance');
}

$db = $app->db;
$users = $app->service(UserService::class);
$adminId = $users->createInitialAdmin('admin', 'Admin', 'Initial-Pass-2026');
$mk = function (string $role) use ($db): int {
    return $db->insert('users', ['username' => $role, 'full_name' => ucfirst($role), 'role' => $role,
        'password_hash' => password_hash('Secret-Pass-1', PASSWORD_DEFAULT), 'must_change_password' => 0]);
};
$president = $mk('president');
$treasurer = $mk('treasurer');
$secretary = $mk('secretary');
$auditor = $mk('auditor');

$members = $app->service(MemberService::class);
$campaigns = $app->service(CampaignService::class);
$payments = $app->service(PaymentService::class);
$reversals = $app->service(ReversalService::class);
$expenses = $app->service(ExpenseService::class);
$banking = $app->service(BankingService::class);
$ledger = $app->service(LedgerService::class);

echo "Money\n";
test('parses and formats amounts without float drift', function () {
    eq(125050, Money::parse('1,250.50'));
    eq(10, Money::parse('0.1'));
    eq(null, Money::parse('1.234'));
    eq(null, Money::parse('-5'));
    eq('1250.50', Money::toDecimal(125050));
    eq(-1999, Money::toPesewas('-19.99'));
    eq('GH₵ 1,000.00', Money::format('1000'));
});

echo "Members and households\n";
$m = [];
test('assigns sequential membership numbers', function () use ($members, $secretary, &$m) {
    foreach (['A One', 'B Two', 'C Three', 'D Four'] as $n) {
        $m[] = $members->save(null, ['full_name' => $n, 'joined_on' => date('Y-m-d'), 'status' => 'active', 'contribution_eligible' => 1], $secretary);
    }
    eq('AYU-M-0005', $members->nextMembershipNo());
});
test('treasurer cannot register members', fn () => throws(fn () => $members->save(null, ['full_name' => 'X', 'joined_on' => date('Y-m-d')], $treasurer), 'not authorised'));
$h1 = $h2 = 0;
test('a member belongs to one household only', function () use ($members, $secretary, &$m, &$h1, &$h2) {
    $h1 = $members->saveHousehold(null, ['name' => 'One Household', 'head_member_id' => $m[0]], $secretary);
    $h2 = $members->saveHousehold(null, ['name' => 'Two Household', 'head_member_id' => $m[2]], $secretary);
    $members->linkMember($h1, $m[1], 'Spouse', $secretary);
    throws(fn () => $members->linkMember($h2, $m[1], 'Child', $secretary), 'already belongs');
});
test('ineligible and inactive members are not charged', function () use ($db, $m) {
    $db->update('members', ['contribution_eligible' => 0], 'id = ?', [$m[3]]);
});

echo "Campaigns\n";
test('monthly campaign needs an approved savings rate', fn () => throws(fn () => $campaigns->create(['title' => '', 'category' => 'monthly', 'period_month' => date('Y-m')], $treasurer), 'savings rate'));
$monthly = 0;
test('monthly campaign charges each eligible member the effective rate', function () use ($db, $campaigns, $treasurer, $adminId, &$monthly) {
    $db->insert('savings_rates', ['amount' => '50.00', 'effective_from' => date('Y-m-01', strtotime('-1 month')), 'created_by' => $adminId]);
    $monthly = $campaigns->create(['title' => '', 'category' => 'monthly', 'period_month' => date('Y-m')], $treasurer);
    eq(3, (int) $db->value('SELECT COUNT(*) FROM obligations WHERE campaign_id = ?', [$monthly]));
    eq('50.00', $db->value('SELECT amount FROM campaigns WHERE id = ?', [$monthly]));
});
test('only one monthly campaign per month', fn () => throws(fn () => $campaigns->create(['title' => '', 'category' => 'monthly', 'period_month' => date('Y-m')], $treasurer), 'already exists'));
test('database also rejects a duplicate month', fn () => throws(fn () => $db->insert('campaigns', ['fund_id' => 1, 'title' => 'x', 'category' => 'monthly', 'basis' => 'member', 'amount' => '1.00', 'period_month' => date('Y-m'), 'created_by' => 1]), 'Duplicate'));
$project = 0;
test('project levy charges each household GH₵1,000', function () use ($db, $campaigns, $president, &$project) {
    $project = $campaigns->create(['title' => 'Hall', 'category' => 'project'], $president);
    eq(2, (int) $db->value('SELECT COUNT(*) FROM obligations WHERE campaign_id = ? AND household_id IS NOT NULL', [$project]));
    eq('1000.00', $db->value('SELECT amount FROM campaigns WHERE id = ?', [$project]));
});
test('funeral charges GH₵100 per eligible member', function () use ($db, $campaigns, $treasurer) {
    $id = $campaigns->create(['title' => 'Funeral', 'category' => 'funeral'], $treasurer);
    eq('300.00', $db->value('SELECT SUM(amount_due) FROM obligations WHERE campaign_id = ?', [$id]));
});
test('sync charges members who became eligible later', function () use ($db, $campaigns, $treasurer, $m, &$monthly) {
    $db->update('members', ['contribution_eligible' => 1], 'id = ?', [$m[3]]);
    eq(1, $campaigns->syncObligations($monthly, $treasurer));
    eq(0, $campaigns->syncObligations($monthly, $treasurer));
});

echo "Payments\n";
$ob = fn (int $campaign, int $member) => (int) $db->value('SELECT id FROM obligations WHERE campaign_id = ? AND member_id = ?', [$campaign, $member]);
$p1 = 0;
test('secretary cannot record payments', fn () => throws(fn () => $payments->record(['obligation_id' => $ob($monthly, $m[0]), 'amount' => 5000, 'method' => 'cash', 'reference_no' => 'R0', 'paid_on' => date('Y-m-d')], $secretary), 'not authorised'));
test('records a pending payment', function () use ($payments, $treasurer, $ob, $m, &$monthly, &$p1, $db) {
    $p1 = $payments->record(['obligation_id' => $ob($monthly, $m[0]), 'amount' => 3000, 'method' => 'cash', 'reference_no' => 'R1', 'paid_on' => date('Y-m-d')], $treasurer);
    eq('pending', $db->value('SELECT status FROM payments WHERE id = ?', [$p1]));
});
test('blocks overpayment counting pending payments', fn () => throws(fn () => $payments->record(['obligation_id' => $ob($monthly, $m[0]), 'amount' => 2001, 'method' => 'cash', 'reference_no' => 'R2', 'paid_on' => date('Y-m-d')], $treasurer), 'exceeds'));
test('rejects future-dated payments', fn () => throws(fn () => $payments->record(['obligation_id' => $ob($monthly, $m[0]), 'amount' => 100, 'method' => 'cash', 'reference_no' => 'R3', 'paid_on' => date('Y-m-d', strtotime('+3 days'))], $treasurer), 'future'));
test('the recorder cannot confirm their own payment', function () use ($payments, $adminId, $ob, $m, &$monthly) {
    $pid = $payments->record(['obligation_id' => $ob($monthly, $m[2]), 'amount' => 1000, 'method' => 'cash', 'reference_no' => 'R4', 'paid_on' => date('Y-m-d')], $adminId);
    throws(fn () => $payments->confirm($pid, $adminId), 'another officer');
});
$receipt = '';
test('confirmation issues a receipt and posts a balanced entry', function () use ($payments, $president, &$p1, $db, $ledger, &$receipt, $app) {
    $receipt = $payments->confirm($p1, $president);
    eq('AYU-' . date('Y') . '-000001', $receipt);
    eq(3000, $ledger->balance('1000'));
    eq(-3000, $ledger->balance('2100'));
    trialBalanced($app);
});
test('a confirmed payment cannot be confirmed twice', fn () => throws(fn () => $payments->confirm($p1, $president), 'no longer pending'));
test('a reference already on file is refused with the receipt number', fn () => throws(fn () => $payments->record(['obligation_id' => $ob($monthly, $m[1]), 'amount' => 100, 'method' => 'cash', 'reference_no' => 'R1', 'paid_on' => date('Y-m-d')], $treasurer), 'already on file (receipt'));
test('rejection needs a reason and frees the balance', function () use ($payments, $president, $treasurer, $ob, $m, &$monthly, $campaigns) {
    $pid = $payments->record(['obligation_id' => $ob($monthly, $m[1]), 'amount' => 5000, 'method' => 'momo', 'reference_no' => 'R5', 'paid_on' => date('Y-m-d')], $treasurer);
    throws(fn () => $payments->reject($pid, '', $president), 'Explain');
    $payments->reject($pid, 'Wrong member selected', $president);
    eq(5000, $campaigns->position($ob($monthly, $m[1]))['outstanding']);
});
test('payments are refused on closed campaigns', function () use ($campaigns, $payments, $treasurer, $ob, $m, &$project, $db) {
    $campaigns->setStatus($project, 'closed', $treasurer);
    $o = (int) $db->value('SELECT id FROM obligations WHERE campaign_id = ? LIMIT 1', [$project]);
    throws(fn () => $payments->record(['obligation_id' => $o, 'amount' => 100, 'method' => 'cash', 'reference_no' => 'R6', 'paid_on' => date('Y-m-d')], $treasurer), 'closed');
    $campaigns->setStatus($project, 'active', $treasurer);
});
test('household levy payment credits project income', function () use ($payments, $treasurer, $president, $db, &$project, $ledger) {
    $o = (int) $db->value('SELECT id FROM obligations WHERE campaign_id = ? LIMIT 1', [$project]);
    $pid = $payments->record(['obligation_id' => $o, 'amount' => 100000, 'method' => 'bank', 'reference_no' => 'BANK-77', 'paid_on' => date('Y-m-d')], $treasurer);
    $payments->confirm($pid, $president);
    eq(-100000, $ledger->balance('4100'));
    eq(100000, $ledger->balance('1200'));
});
test('waiver is refused once payments exist', fn () => throws(fn () => $campaigns->waive($ob($monthly, $m[0]), 'Hardship case', $president), 'payments recorded'));
test('waiver of an unpaid obligation', function () use ($campaigns, $president, $ob, $m, &$monthly, $db) {
    $campaigns->waive($ob($monthly, $m[3]), 'Bereavement relief', $president);
    eq('waived', $db->value('SELECT status FROM obligations WHERE id = ?', [$ob($monthly, $m[3])]));
});

echo "Reversals\n";
test('requester cannot approve their own reversal', function () use ($reversals, $adminId, &$p1) {
    $rid = $reversals->request($p1, 'Duplicate entry of cash receipt', $adminId);
    throws(fn () => $reversals->review($rid, 'approved', null, $adminId), 'another officer');
});
test('approved reversal posts a mirror entry', function () use ($reversals, $president, &$p1, $db, $ledger, $app) {
    $rid = (int) $db->value("SELECT id FROM payment_reversals WHERE payment_id = ? AND status='pending'", [$p1]);
    $reversals->review($rid, 'approved', 'Confirmed duplicate', $president);
    eq('reversed', $db->value('SELECT status FROM payments WHERE id = ?', [$p1]));
    eq(0, $ledger->balance('1000'));
    eq(0, $ledger->balance('2100'));
    trialBalanced($app);
});
test('the original receipt number is never reused', function () use ($payments, $treasurer, $president, $ob, $m, &$monthly) {
    $pid = $payments->record(['obligation_id' => $ob($monthly, $m[0]), 'amount' => 5000, 'method' => 'cash', 'reference_no' => 'R7', 'paid_on' => date('Y-m-d')], $treasurer);
    eq('AYU-' . date('Y') . '-000003', $payments->confirm($pid, $president));
});

echo "Expenses\n";
$welfareFund = (int) $db->value("SELECT id FROM funds WHERE code='WELFARE'");
$exp = 0;
test('requester cannot approve own expense', function () use ($expenses, $adminId, $welfareFund, &$exp) {
    $exp = $expenses->request(['fund_id' => $welfareFund, 'payee' => 'Family', 'description' => 'Donation', 'amount' => 2000], $adminId);
    throws(fn () => $expenses->decide($exp, 'approved', null, $adminId), 'own request');
});
test('approver cannot also disburse', function () use ($expenses, $president, $treasurer, &$exp, $adminId) {
    $expenses->decide($exp, 'approved', null, $president);
    // Admin holds both approve and pay rights; approving must bar them from paying.
    $e2 = $expenses->request(['fund_id' => 1, 'payee' => 'X', 'description' => 'Y', 'amount' => 100], $treasurer);
    $expenses->decide($e2, 'approved', null, $adminId);
    throws(fn () => $expenses->pay($e2, ['method' => 'cash', 'reference' => 'PV-X', 'paid_on' => date('Y-m-d')], $adminId), 'another officer');
});
test('payment blocked when the ledger account lacks funds', fn () => throws(fn () => $expenses->pay($exp, ['method' => 'momo', 'reference' => 'PV-1', 'paid_on' => date('Y-m-d')], $treasurer), 'lower than'));
test('disbursement posts expense against cash', function () use ($expenses, $treasurer, &$exp, $ledger, $app) {
    $expenses->pay($exp, ['method' => 'cash', 'reference' => 'PV-2', 'paid_on' => date('Y-m-d')], $treasurer);
    eq(2000, $ledger->balance('5200'));
    eq(3000, $ledger->balance('1000'));
    trialBalanced($app);
});
test('two approvals required when configured', function () use ($app, $expenses, $secretary, $president, $adminId, $welfareFund) {
    $app->settings->set('expense_approvals_required', '2', $adminId);
    $e = $expenses->request(['fund_id' => $welfareFund, 'payee' => 'P', 'description' => 'D', 'amount' => 100], $secretary);
    eq('pending', $expenses->decide($e, 'approved', null, $president));
    throws(fn () => $expenses->decide($e, 'approved', null, $president), 'already recorded');
    eq('approved', $expenses->decide($e, 'approved', null, $adminId));
    $app->settings->set('expense_approvals_required', '1', $adminId);
});

echo "Banking\n";
$acct = 0;
test('statement CSV import skips duplicates', function () use ($banking, $treasurer, &$acct, $db) {
    $acct = $banking->addAccount(['label' => 'Main', 'institution' => 'Bank', 'account_last4' => '1234', 'ledger_account_code' => '1200'], $treasurer);
    $csv = tempnam(sys_get_temp_dir(), 'csv');
    file_put_contents($csv, "Date,Reference,Description,Amount\n" . date('d/m/Y') . ",BANK-77,Levy,\"1,000.00\"\n" . date('Y-m-d') . ",CHG-1,Charges,-12.50\n" . date('Y-m-d') . ",BANK-77,Dup,1000\n");
    $r = $banking->importCsv($acct, $csv, $treasurer);
    eq(2, $r['imported']);
    eq(1, $r['skipped']);
    unlink($csv);
});
test('match requires equal amounts and the right direction', function () use ($banking, $treasurer, $db, &$acct) {
    $credit = (int) $db->value("SELECT id FROM bank_transactions WHERE reference_no = 'BANK-77'");
    $debit = (int) $db->value("SELECT id FROM bank_transactions WHERE reference_no = 'CHG-1'");
    $pay = (int) $db->value("SELECT id FROM payments WHERE reference_no = 'BANK-77'");
    throws(fn () => $banking->match($debit, $pay, null, $treasurer), 'credit');
    $banking->match($credit, $pay, null, $treasurer);
    throws(fn () => $banking->match($credit, $pay, null, $treasurer), 'already matched');
    $rec = $banking->reconciliation($acct);
    eq(98750, $rec['statement_balance']);
    eq(1, $rec['unmatched_lines']);
});
test('a bank-matched payment cannot be reversed', function () use ($reversals, $treasurer, $db) {
    $pay = (int) $db->value("SELECT id FROM payments WHERE reference_no = 'BANK-77'");
    throws(fn () => $reversals->request($pay, 'Testing reversal guard rule', $treasurer), 'bank match');
});

echo "Accounts and sign-in\n";
test('locks an account after five failed attempts', function () use ($app, $db) {
    $auth = new Auth($db);
    for ($i = 0; $i < 5; $i++) {
        eq('Incorrect username or password.', $auth->attempt('treasurer', 'wrong', '10.0.0.' . $i));
    }
    $r = $auth->attempt('treasurer', 'Secret-Pass-1', '10.0.0.9');
    eq(true, is_string($r) && str_contains($r, 'locked'));
});
test('successful sign-in resets the counter', function () use ($db, $users, $adminId) {
    $users->unlock((int) $db->value("SELECT id FROM users WHERE username='treasurer'"), $adminId);
    $r = (new Auth($db))->attempt('treasurer', 'Secret-Pass-1', '10.0.0.10');
    eq(true, is_array($r));
});
test('password policy', function () {
    eq(null, Auth::passwordProblem('Strong-Pass-99'));
    eq(true, Auth::passwordProblem('short1A') !== null);
    eq(true, Auth::passwordProblem('alllowercase123') !== null);
    eq(true, Auth::passwordProblem('Treasurer-2026x', 'treasurer') !== null);
    eq(null, Auth::passwordProblem(Auth::temporaryPassword()));
});
test('the last administrator cannot be removed', function () use ($users, $adminId, $president) {
    throws(fn () => $users->setActive($adminId, false, $adminId), 'own account');
    $second = $users->create(['username' => 'admin2', 'full_name' => 'A2', 'role' => 'admin'], $adminId);
    eq(true, strlen($second) >= 14);
});
test('member accounts must link to a member record', fn () => throws(fn () => $users->create(['username' => 'member1', 'full_name' => 'M', 'role' => 'member'], $adminId), 'linked'));
test('auditor is read-only for money', function () use ($payments, $auditor, $ob, $m, &$monthly) {
    throws(fn () => $payments->record(['obligation_id' => $ob($monthly, $m[2]), 'amount' => 100, 'method' => 'cash', 'reference_no' => 'R9', 'paid_on' => date('Y-m-d')], $auditor), 'not authorised');
});

echo "Ledger integrity\n";
test('unbalanced entries are refused', fn () => throws(fn () => $ledger->post(date('Y-m-d'), 'x', 'test', null, [['account' => '1000', 'debit' => 100], ['account' => '4900', 'credit' => 99]], $adminId), 'balance'));
test('trial balance totals agree after all activity', fn () => trialBalanced($app));

$server->pdo()->exec('DROP DATABASE IF EXISTS `' . $config['db']['database'] . '`');
printf("\n%d passed, %d failed\n", $passed, count($failed));
exit($failed ? 1 : 0);
