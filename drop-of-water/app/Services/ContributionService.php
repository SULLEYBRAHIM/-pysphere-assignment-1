<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Core\RuleException;
use App\Core\Settings;
use App\Models\Transaction;

/**
 * Records, approves and reverses contributions.
 *
 * Every public method that writes runs in one database transaction and locks
 * the member's account row first, so two collectors posting for the same
 * member at the same moment are handled one after the other.
 */
final class ContributionService
{
    /**
     * Works out what a payment would do, without saving anything. The preview
     * and the real posting use the same engine, so they cannot disagree.
     *
     * @param array{type:string,quantity?:int,until?:?string,amount?:int} $period
     */
    public static function quote(int $memberId, array $period, ?string $paymentDate = null): array
    {
        $member = Database::one('SELECT m.status, a.* FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.id=?', [$memberId]);
        $calendar = MemberLedger::calendar($memberId);
        $paid = MemberLedger::paidDates($memberId);
        $credit = Money::minor($member['unapplied_credit']);
        $start = $member['contribution_start_date'] ?? ($paymentDate ?? Clock::today());
        $first = CoverageEngine::nextUnpaid($start, $paid, $calendar);
        if ($first === null) {
            throw new RuleException('This account is not active, so no contribution days are due.');
        }

        $quantity = max(1, (int) ($period['quantity'] ?? 1));
        switch ($period['type']) {
            case 'amount':
                $amount = (int) ($period['amount'] ?? 0);
                break;
            case 'days':
                self::limit($quantity <= CoverageEngine::MAX_DAYS);
                $amount = CoverageEngine::costOfDays($start, $quantity, $paid, $calendar) - $credit;
                break;
            case 'weeks':
            case 'months':
                self::limit($quantity <= ($period['type'] === 'weeks' ? 520 : 120));
                $amount = CoverageEngine::costThrough($first, CoverageEngine::periodEnd($first, $period['type'], $quantity), $paid, $calendar) - $credit;
                break;
            case 'until':
                $until = (string) ($period['until'] ?? '');
                if (!Dates::valid($until) || $until < $first) {
                    throw new RuleException('Choose an end date on or after ' . fdate($first) . ', the next unpaid day.', ['until' => 'Choose a date on or after ' . fdate($first) . '.']);
                }
                self::limit(Dates::diff($first, $until) <= CoverageEngine::MAX_DAYS);
                $amount = CoverageEngine::costThrough($first, $until, $paid, $calendar) - $credit;
                break;
            case 'arrears':
                $amount = CoverageEngine::costThrough($first, Clock::today(), $paid, $calendar) - $credit;
                break;
            default:
                throw new RuleException('Choose what the member is paying for.');
        }
        $amount = max(0, $amount);
        $result = CoverageEngine::allocate($amount, $credit, $start, $paid, $calendar);
        $position = CoverageEngine::position($start, $paid + $result['days'], $calendar);
        $dates = array_keys($result['days']);
        $missed = CoverageEngine::missedDays($first, Clock::today(), $paid, $calendar);

        return [
            'amount' => $amount, 'credit_before' => $credit, 'credit_after' => $result['credit'],
            'days' => count($dates), 'from' => $dates[0] ?? null, 'to' => $dates ? end($dates) : null,
            'previous_expiry' => $member['covered_until'], 'new_expiry' => $position['expiry'], 'next' => $position['next'],
            'rate' => $calendar->rateOn($first), 'arrears_days' => count($missed), 'arrears_amount' => array_sum($missed),
            'arrears_cleared' => count(array_filter($dates, static fn ($d) => $d < Clock::today())),
        ];
    }

    private static function limit(bool $ok): void
    {
        if (!$ok) {
            throw new RuleException('The longest period you can pay for at once is ten years.', ['quantity' => 'Too long. The limit is ten years.']);
        }
    }

    /**
     * Records a payment. Returns the transaction ID.
     *
     * @param array{member_id:int,amount:int,method_id:int,date?:string,external_reference?:string,notes?:string,
     *              period_type?:string,period_quantity?:?int,once:string,confirm_duplicate?:bool} $in amount in pesewas
     */
    public static function record(array $in): int
    {
        if ($in['amount'] <= 0) {
            throw new RuleException('Enter an amount above zero.', ['amount' => 'Enter an amount above zero.']);
        }
        $now = Clock::now();
        $date = $in['date'] ?? Clock::today();
        if ($date > Clock::today()) {
            throw new RuleException('The payment date cannot be in the future.', ['date' => 'Choose today or an earlier date.']);
        }
        $method = Database::one("SELECT * FROM payment_methods WHERE id=? AND status='active'", [$in['method_id']]);
        if (!$method) {
            throw new RuleException('Choose a payment method.', ['method_id' => 'Choose a payment method.']);
        }
        $external = trim((string) ($in['external_reference'] ?? ''));
        if ($method['needs_reference'] && $external === '') {
            throw new RuleException("Enter the {$method['name']} reference.", ['external_reference' => 'Needed for ' . $method['name'] . '.']);
        }

        $work = static function () use ($in, $now, $date, $method, $external): int {
            $account = self::lock($in['member_id']);
            if ($account['status'] !== 'Active') {
                throw new RuleException("This account is {$account['status']}. Reactivate it before recording a contribution.");
            }
            if ($date < $account['registration_date']) {
                throw new RuleException('The payment date is before the member registered.', ['date' => 'Registered on ' . fdate($account['registration_date']) . '.']);
            }
            self::guardDuplicates($in, $method, $external);

            $needsApproval = !Auth::can('transactions.approve')
                && (Settings::get('approval_mode') === 'all' || (Settings::get('approval_mode') === 'non_cash' && !$method['is_cash']));

            $transactionId = Database::insert('transactions', [
                'reference' => Sequence::reference('CON'), 'type' => 'contribution', 'member_id' => $in['member_id'],
                'member_no' => $account['member_no'], 'member_name' => $account['full_name'], 'amount' => Money::decimal($in['amount']),
                'payment_method_id' => $method['id'], 'external_reference' => $external === '' ? null : $external,
                'transaction_date' => $date === Clock::today() ? $now : $date . ' ' . substr($now, 11),
                'status' => 'pending', 'recorded_by' => Auth::id(), 'notes' => ($in['notes'] ?? '') === '' ? null : $in['notes'],
                'idempotency_key' => $in['once'], 'created_at' => $now,
            ]);
            Database::insert('contributions', [
                'transaction_id' => $transactionId, 'member_id' => $in['member_id'], 'amount' => Money::decimal($in['amount']),
                'period_type' => $in['period_type'] ?? 'amount', 'period_quantity' => $in['period_quantity'] ?? null, 'created_at' => $now,
            ]);
            Audit::log('contribution.recorded', 'Recorded ' . Money::format($in['amount']) . " from {$account['full_name']} ({$account['member_no']})" . ($needsApproval ? ', awaiting approval' : ''),
                'transaction', $transactionId, null, ['amount' => Money::decimal($in['amount']), 'method' => $method['name']]);
            if ($needsApproval) {
                NotificationService::alertStaff('transactions.approve', 'contribution_pending', 'Contribution awaiting approval',
                    Money::format($in['amount']) . " from {$account['full_name']} by {$method['name']} needs approval.", "/transactions/$transactionId", "pending:$transactionId");
            } else {
                self::apply($transactionId, $account);
            }
            return $transactionId;
        };

        try {
            return Database::transaction($work);
        } catch (\PDOException $error) {
            // The same form submitted twice: answer with the transaction the first one made.
            if (Database::isDuplicate($error)) {
                $existing = Database::value('SELECT id FROM transactions WHERE idempotency_key=? AND recorded_by=?', [$in['once'], Auth::id()]);
                if ($existing) {
                    return (int) $existing;
                }
            }
            throw $error;
        }
    }

    /** Catches the same payment typed in twice, which a form token cannot. */
    private static function guardDuplicates(array $in, array $method, string $external): void
    {
        if (Database::value('SELECT 1 FROM transactions WHERE idempotency_key=?', [$in['once']])) {
            return; // the unique key will stop it and record() returns the first one
        }
        if ($external !== '') {
            $used = Database::value("SELECT reference FROM transactions WHERE payment_method_id=? AND external_reference=? AND type='contribution' AND status IN ('pending','approved')", [$method['id'], $external]);
            if ($used) {
                throw new RuleException("Reference $external was already recorded as $used.", ['external_reference' => "Already used on $used."]);
            }
        }
        if (empty($in['confirm_duplicate'])) {
            $twin = Database::one("SELECT reference, created_at FROM transactions WHERE member_id=? AND type='contribution' AND amount=? AND status IN ('pending','approved') AND created_at > ? ORDER BY id DESC LIMIT 1",
                [$in['member_id'], Money::decimal($in['amount']), Clock::shift('-10 minutes')]);
            if ($twin) {
                throw new RuleException("The same amount was recorded for this member at " . fdate($twin['created_at'], 'g:ia') . " ({$twin['reference']}). Tick the box to confirm this is a second payment.", ['confirm_duplicate' => 'duplicate']);
            }
        }
    }

    /** Locks the account and returns it joined to the member. */
    private static function lock(int $memberId): array
    {
        $account = Database::one('SELECT a.*, m.member_no, m.full_name, m.status, m.registration_date FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE a.member_id=? FOR UPDATE', [$memberId]);
        if (!$account) {
            throw new RuleException('Member not found.');
        }
        return $account;
    }

    /** Turns a pending contribution into paid days. The account must already be locked. */
    private static function apply(int $transactionId, array $account): void
    {
        $now = Clock::now();
        $memberId = (int) $account['member_id'];
        $contribution = Database::one('SELECT c.*, t.transaction_date FROM contributions c JOIN transactions t ON t.id=c.transaction_id WHERE c.transaction_id=?', [$transactionId]);
        $amount = Money::minor($contribution['amount']);
        $creditBefore = Money::minor($account['unapplied_credit']);
        // "Start with the first payment" accounts begin on this payment's date.
        $start = $account['contribution_start_date'] ?? substr($contribution['transaction_date'], 0, 10);

        $calendar = MemberLedger::calendar($memberId);
        $paid = MemberLedger::paidDates($memberId);
        $first = CoverageEngine::nextUnpaid($start, $paid, $calendar);
        $result = CoverageEngine::allocate($amount, $creditBefore, $start, $paid, $calendar);
        self::writeAllocations($memberId, (int) $contribution['id'], $result['days']);
        $dates = array_keys($result['days']);
        $position = CoverageEngine::position($start, $paid + $result['days'], $calendar);

        Database::update('contributions', [
            'status' => 'confirmed', 'credit_before' => Money::decimal($creditBefore), 'credit_after' => Money::decimal($result['credit']),
            'days_covered' => count($dates), 'coverage_start' => $dates[0] ?? null, 'coverage_end' => $dates ? end($dates) : null,
            'applied_order' => 1 + (int) Database::value('SELECT MAX(applied_order) FROM contributions WHERE member_id=?', [$memberId]), 'applied_at' => $now,
        ], 'id=?', [$contribution['id']]);
        self::creditEntry($memberId, (int) $contribution['id'], $creditBefore, $result['credit']);

        Database::update('transactions', [
            'status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => $now,
            'daily_rate' => Money::decimal($first === null ? 0 : $calendar->rateOn($first)), 'days_covered' => count($dates),
            'previous_expiry' => $account['covered_until'], 'new_expiry' => $position['expiry'], 'next_payment_date' => $position['next'],
            'remaining_credit' => Money::decimal($result['credit']),
        ], 'id=?', [$transactionId]);

        $deposits = Money::minor($account['total_deposits']) + $amount;
        Database::update('member_accounts', [
            'total_deposits' => Money::decimal($deposits), 'balance' => Money::decimal(Money::minor($account['balance']) + $amount),
            'unapplied_credit' => Money::decimal($result['credit']), 'contribution_start_date' => $start,
            'covered_until' => $position['expiry'], 'next_payment_date' => $position['next'],
            'last_payment_at' => $contribution['transaction_date'], 'updated_at' => $now,
        ], 'member_id=?', [$memberId]);

        ReceiptService::issue($transactionId);
        $transaction = Transaction::find($transactionId);
        NotificationService::member($memberId, 'contribution_recorded', [
            'amount' => Money::format($amount), 'payment_date' => fdate($transaction['transaction_date'], 'j F Y'), 'days_covered' => (string) count($dates),
            'expiry_date' => fdate($position['expiry'], 'j F Y'), 'next_payment_date' => fdate($position['next'], 'j F Y'), 'reference' => $transaction['reference'],
        ], "recorded:$transactionId", '/my/contributions');
    }

    /** @param array<string,int> $days */
    private static function writeAllocations(int $memberId, int $contributionId, array $days): void
    {
        $now = Clock::now();
        foreach (array_chunk($days, 200, true) as $chunk) {
            $rows = $params = $records = $recordParams = [];
            foreach ($chunk as $date => $rate) {
                $rows[] = '(?,?,?,?,?)';
                array_push($params, $contributionId, $memberId, $date, Money::decimal($rate), $now);
                $records[] = "(?,?,?,'paid',?,?)";
                array_push($recordParams, $memberId, $date, Money::decimal($rate), $contributionId, $now);
            }
            Database::run('INSERT INTO contribution_allocations (contribution_id, member_id, contribution_date, amount, created_at) VALUES ' . implode(',', $rows), $params);
            // A day freed by a reversal already has an 'unpaid' row; take it over.
            Database::run('INSERT INTO daily_contribution_records (member_id, contribution_date, amount, status, contribution_id, updated_at) VALUES ' . implode(',', $records)
                . ' ON DUPLICATE KEY UPDATE amount=VALUES(amount), status=VALUES(status), contribution_id=VALUES(contribution_id), updated_at=VALUES(updated_at)', $recordParams);
        }
    }

    private static function creditEntry(int $memberId, ?int $contributionId, int $before, int $after, bool $adjustment = false): void
    {
        if ($before === $after) {
            return;
        }
        Database::insert('contribution_credits', [
            'member_id' => $memberId, 'contribution_id' => $contributionId,
            'entry' => $adjustment ? 'adjusted' : ($after > $before ? 'carried_forward' : 'applied'),
            'amount' => Money::decimal($after - $before), 'balance_after' => Money::decimal($after), 'created_at' => Clock::now(),
        ]);
    }

    public static function approve(int $transactionId): void
    {
        Database::transaction(static function () use ($transactionId) {
            $transaction = self::pending($transactionId);
            if ((int) $transaction['recorded_by'] === Auth::id() && !Auth::isSuper()) {
                throw new RuleException('Someone other than the person who recorded it must approve a contribution.');
            }
            $account = self::lock((int) $transaction['member_id']);
            if ($account['status'] !== 'Active') {
                throw new RuleException("This account is {$account['status']}. Reactivate it first, or reject the payment.");
            }
            self::apply($transactionId, $account);
            Audit::log('contribution.approved', "Approved {$transaction['reference']} for {$transaction['member_name']}", 'transaction', $transactionId);
        });
    }

    public static function reject(int $transactionId, string $reason): void
    {
        Database::transaction(static function () use ($transactionId, $reason) {
            $transaction = self::pending($transactionId);
            Database::update('transactions', ['status' => 'rejected', 'approved_by' => Auth::id(), 'approved_at' => Clock::now(), 'review_note' => $reason], 'id=?', [$transactionId]);
            Database::update('contributions', ['status' => 'rejected'], 'transaction_id=?', [$transactionId]);
            Audit::log('contribution.rejected', "Rejected {$transaction['reference']}: $reason", 'transaction', $transactionId);
        });
    }

    private static function pending(int $transactionId): array
    {
        $transaction = Database::one("SELECT * FROM transactions WHERE id=? AND type='contribution' FOR UPDATE", [$transactionId]);
        if (!$transaction || $transaction['status'] !== 'pending') {
            throw new RuleException('This transaction is no longer waiting for approval.');
        }
        return $transaction;
    }

    /**
     * Reverses an approved contribution.
     *
     * The payment's days are freed. Any later payments are then laid down again
     * from the oldest unpaid day, each at the rates it was originally bought at,
     * so the member never has a hole in the middle of paid-up time. The original
     * transactions and their receipts keep the figures they were issued with;
     * superseded allocations stay on file as 'reallocated'.
     */
    public static function reverse(int $transactionId, string $reason): int
    {
        return Database::transaction(static function () use ($transactionId, $reason): int {
            $memberId = (int) Database::value("SELECT member_id FROM transactions WHERE id=? AND type='contribution'", [$transactionId]);
            $account = self::lock($memberId);
            $transaction = Database::one('SELECT * FROM transactions WHERE id=? FOR UPDATE', [$transactionId]);
            if ($transaction['status'] !== 'approved') {
                throw new RuleException('Only approved transactions can be reversed.');
            }
            $amount = Money::minor($transaction['amount']);
            $available = Money::minor($account['balance']) - WithdrawalService::reserved($memberId);
            if ($available < $amount) {
                throw new RuleException('This money has already been withdrawn or is reserved for an approved withdrawal. Only ' . Money::format(max(0, $available)) . ' is available to reverse.');
            }
            $now = Clock::now();
            $contribution = Database::one('SELECT * FROM contributions WHERE transaction_id=?', [$transactionId]);
            $order = (int) $contribution['applied_order'];

            // 1. Credit on hand just before this payment = earlier money minus the days it still pays for.
            $credit = Money::minor(Database::value("SELECT SUM(amount) FROM contributions WHERE member_id=? AND status='confirmed' AND applied_order < ?", [$memberId, $order]))
                - Money::minor(Database::value("SELECT SUM(a.amount) FROM contribution_allocations a JOIN contributions c ON c.id=a.contribution_id WHERE a.member_id=? AND a.status='active' AND c.applied_order < ?", [$memberId, $order]));

            // 2. Free this payment's days and those of every later payment.
            $later = Database::all("SELECT * FROM contributions WHERE member_id=? AND status='confirmed' AND applied_order > ? ORDER BY applied_order", [$memberId, $order]);
            $freed = array_merge([(int) $contribution['id']], array_map(static fn ($c) => (int) $c['id'], $later));
            Database::run("UPDATE daily_contribution_records SET status='unpaid', contribution_id=NULL, updated_at=? WHERE contribution_id IN (" . Database::marks($freed) . ')', array_merge([$now], $freed));
            Database::run("UPDATE contribution_allocations SET status=IF(contribution_id=?,'reversed','reallocated'), closed_at=? WHERE status='active' AND contribution_id IN (" . Database::marks($freed) . ')', array_merge([$contribution['id'], $now], $freed));
            Database::update('contributions', ['status' => 'reversed'], 'id=?', [$contribution['id']]);

            // 3. Lay the later payments down again, in order.
            $start = $account['contribution_start_date'];
            $calendar = MemberLedger::calendar($memberId);
            foreach ($later as $next) {
                $result = CoverageEngine::allocate(Money::minor($next['amount']), $credit, $start, MemberLedger::paidDates($memberId), $calendar, $next['applied_at']);
                self::writeAllocations($memberId, (int) $next['id'], $result['days']);
                Database::update('contributions', ['reallocated_at' => $now], 'id=?', [$next['id']]);
                $credit = $result['credit'];
            }
            self::creditEntry($memberId, (int) $contribution['id'], Money::minor($account['unapplied_credit']), $credit, true);

            // 4. Post the reversal and bring the account up to date.
            Database::update('transactions', ['status' => 'reversed', 'review_note' => $reason], 'id=?', [$transactionId]);
            $hasPayments = (bool) Database::value("SELECT 1 FROM contributions WHERE member_id=? AND status='confirmed' LIMIT 1", [$memberId]);
            Database::update('member_accounts', [
                'total_deposits' => Money::decimal(Money::minor($account['total_deposits']) - $amount),
                'balance' => Money::decimal(Money::minor($account['balance']) - $amount), 'unapplied_credit' => Money::decimal($credit),
                'contribution_start_date' => $account['start_mode'] === 'first_payment' && !$hasPayments ? null : $start,
                'last_payment_at' => Database::value("SELECT MAX(transaction_date) FROM transactions WHERE member_id=? AND type='contribution' AND status='approved'", [$memberId]),
            ], 'member_id=?', [$memberId]);
            $position = MemberLedger::refresh($memberId);
            $reversalId = Transaction::postReversal($transaction, $reason, [
                'previous_expiry' => $account['covered_until'], 'new_expiry' => $position['expiry'],
                'next_payment_date' => $position['next'], 'remaining_credit' => Money::decimal($credit),
            ]);
            Audit::log('contribution.reversed', "Reversed {$transaction['reference']} (" . Money::format($amount) . ") for {$transaction['member_name']}: $reason", 'transaction', $transactionId,
                ['expiry' => $account['covered_until'], 'balance' => $account['balance']], ['expiry' => $position['expiry'], 'payments_moved' => count($later)]);
            NotificationService::member($memberId, 'contribution_reversed', ['amount' => Money::format($amount), 'reference' => $transaction['reference'], 'reason' => $reason], "reversed:$transactionId", '/my/contributions');
            return $reversalId;
        });
    }
}
