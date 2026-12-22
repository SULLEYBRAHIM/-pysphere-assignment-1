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
 * Withdrawals move through: pending -> approved -> completed (paid out),
 * or rejected / cancelled. Approval reserves the money; payout posts it.
 *
 * Withdrawals change the savings balance only. Paid contribution days stay
 * paid: coverage and balance are separate on purpose.
 */
final class WithdrawalService
{
    /** Money promised to approved requests that are not paid out yet. */
    public static function reserved(int $memberId, int $exceptRequest = 0): int
    {
        return Money::minor(Database::value("SELECT SUM(amount) FROM withdrawal_requests WHERE member_id=? AND status='approved' AND id<>?", [$memberId, $exceptRequest]));
    }

    /** Confirmed deposits - completed withdrawals - charges - reserved money. */
    public static function available(int $memberId): int
    {
        return max(0, Money::minor(Database::value('SELECT balance FROM member_accounts WHERE member_id=?', [$memberId])) - self::reserved($memberId));
    }

    public static function fee(int $gross): int
    {
        // Percentage is kept to two decimals; work in 1/10,000ths and round half up.
        $percent = Money::minor(Settings::get('wd_fee_percent', '0'));
        $fee = Money::minor(Settings::get('wd_fee_flat', '0')) + intdiv($gross * $percent + 5000, 10000);
        return min($fee, $gross);
    }

    /** @param array{member_id:int,type:string,amount:int,method_id:int,details:string,reason:string} $in */
    public static function request(array $in): int
    {
        return Database::transaction(static function () use ($in): int {
            $member = Database::one('SELECT m.*, a.balance FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE m.id=? FOR UPDATE', [$in['member_id']]);
            if (!$member || $member['status'] !== 'Active') {
                throw new RuleException('Withdrawals can only be requested from an active account.');
            }
            if (Database::value("SELECT 1 FROM withdrawal_requests WHERE member_id=? AND status IN ('pending','approved')", [$in['member_id']])) {
                throw new RuleException('There is already an open withdrawal request on this account.');
            }
            $available = self::available($in['member_id']);
            $full = $in['type'] === 'full';
            $amount = $full ? $available : $in['amount'];
            self::checkPolicy($member, $amount, $available, $full);
            $method = Database::one("SELECT * FROM payment_methods WHERE id=? AND status='active'", [$in['method_id']]);
            if (!$method) {
                throw new RuleException('Choose how the money should be paid.', ['method_id' => 'Choose a payment method.']);
            }
            if (!$method['is_cash'] && $in['details'] === '') {
                throw new RuleException('Enter the account or wallet to pay into.', ['details' => 'Enter the number and the name on the account.']);
            }
            $number = Sequence::reference('WRQ');
            $id = Database::insert('withdrawal_requests', [
                'request_no' => $number, 'member_id' => $in['member_id'], 'request_type' => $full ? 'full' : 'partial', 'amount' => Money::decimal($amount),
                'reason' => $in['reason'], 'payment_method_id' => $method['id'], 'payout_details' => $in['details'],
                'requested_by' => Auth::id(), 'requested_at' => Clock::now(),
            ]);
            Audit::log('withdrawal.requested', "Requested withdrawal $number of " . Money::format($amount) . " for {$member['full_name']}", 'withdrawal_request', $id);
            NotificationService::alertStaff('withdrawals.approve', 'withdrawal_requested', 'New withdrawal request', Money::format($amount) . " requested by {$member['full_name']}.", "/withdrawals/$id", "wrequest:$id");
            return $id;
        });
    }

    private static function checkPolicy(array $member, int $amount, int $available, bool $full): void
    {
        $today = Clock::today();
        if ($amount <= 0) {
            throw new RuleException('There is nothing available to withdraw.', ['amount' => 'Enter an amount above zero.']);
        }
        if ($amount > $available) {
            throw new RuleException('The available balance is ' . Money::format($available) . '.', ['amount' => 'More than the available balance of ' . Money::format($available) . '.']);
        }
        if ($full && !Settings::on('wd_allow_full')) {
            throw new RuleException('Full withdrawals are not allowed at the moment.');
        }
        if (!$full) {
            $minimum = Money::minor(Settings::get('wd_min_amount'));
            if ($amount < $minimum) {
                throw new RuleException('The smallest withdrawal is ' . Money::format($minimum) . '.', ['amount' => 'At least ' . Money::format($minimum) . '.']);
            }
            $keep = Money::minor(Settings::get('wd_min_balance'));
            if ($available - $amount < $keep) {
                throw new RuleException('At least ' . Money::format($keep) . ' must stay in the account.', ['amount' => 'At most ' . Money::format(max(0, $available - $keep)) . '.']);
            }
        }
        $wait = Settings::int('wd_min_membership_days');
        if (Dates::diff($member['registration_date'], $today) < $wait) {
            throw new RuleException("Withdrawals open $wait days after registration.");
        }
        $gap = Settings::int('wd_min_days_between');
        $last = Database::value("SELECT MAX(completed_at) FROM withdrawals WHERE member_id=? AND status='completed'", [$member['id']]);
        if ($gap > 0 && $last && Dates::diff(substr($last, 0, 10), $today) < $gap) {
            throw new RuleException("There must be $gap days between withdrawals. The last one was on " . fdate($last) . '.');
        }
    }

    public static function approve(int $id, string $note): void
    {
        Database::transaction(static function () use ($id, $note) {
            $request = self::open($id, 'pending');
            self::separateDuties($request);
            $available = self::available((int) $request['member_id']);
            if (Money::minor($request['amount']) > $available) {
                throw new RuleException('The available balance has dropped to ' . Money::format($available) . '. Reject this request and ask for a new one.');
            }
            self::review($request, 'approved', $note);
            NotificationService::member((int) $request['member_id'], 'withdrawal_approved', ['amount' => money($request['amount']), 'request_no' => $request['request_no']], "wapproved:$id", '/my/withdrawals');
        });
    }

    public static function reject(int $id, string $reason): void
    {
        Database::transaction(static function () use ($id, $reason) {
            $request = Database::one('SELECT * FROM withdrawal_requests WHERE id=? FOR UPDATE', [$id]);
            if (!$request || !in_array($request['status'], ['pending', 'approved'], true)) {
                throw new RuleException('This request is already closed.');
            }
            self::review($request, 'rejected', $reason);
            NotificationService::member((int) $request['member_id'], 'withdrawal_rejected', ['amount' => money($request['amount']), 'request_no' => $request['request_no'], 'reason' => $reason], "wrejected:$id", '/my/withdrawals');
        });
    }

    /** A member may cancel only their own pending request. */
    public static function cancel(int $id, int $memberId): void
    {
        Database::transaction(static function () use ($id, $memberId) {
            $request = self::open($id, 'pending');
            if ((int) $request['member_id'] !== $memberId) {
                throw new RuleException('Request not found.');
            }
            self::review($request, 'cancelled', 'Cancelled by the member');
        });
    }

    /** Pays out an approved request: posts the withdrawal, any fee, and the receipt. */
    public static function complete(int $id, string $externalReference): int
    {
        return Database::transaction(static function () use ($id, $externalReference): int {
            $request = self::open($id, 'approved');
            $memberId = (int) $request['member_id'];
            $account = Database::one('SELECT a.*, m.member_no, m.full_name FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE a.member_id=? FOR UPDATE', [$memberId]);
            $method = Database::one('SELECT * FROM payment_methods WHERE id=?', [$request['payment_method_id']]);
            if ($method['needs_reference'] && $externalReference === '') {
                throw new RuleException("Enter the {$method['name']} payout reference.", ['external_reference' => 'Needed for ' . $method['name'] . '.']);
            }
            $gross = Money::minor($request['amount']);
            $balance = Money::minor($account['balance']);
            if ($gross > $balance - self::reserved($memberId, $id)) {
                throw new RuleException('The balance no longer covers this withdrawal.');
            }
            $fee = self::fee($gross);
            $net = $gross - $fee;
            if ($net <= 0) {
                throw new RuleException('The withdrawal fee is larger than the amount. Check the withdrawal rules.');
            }
            $now = Clock::now();
            $base = [
                'member_id' => $memberId, 'member_no' => $account['member_no'], 'member_name' => $account['full_name'], 'payment_method_id' => $method['id'],
                'transaction_date' => $now, 'status' => 'approved', 'recorded_by' => Auth::id(), 'approved_by' => $request['reviewed_by'], 'approved_at' => $request['reviewed_at'], 'created_at' => $now,
            ];
            $transactionId = Database::insert('transactions', $base + [
                'reference' => Sequence::reference('WDR'), 'type' => 'withdrawal', 'amount' => Money::decimal($net),
                'external_reference' => $externalReference === '' ? null : $externalReference, 'notes' => 'Request ' . $request['request_no'], 'idempotency_key' => "withdrawal:$id",
            ]);
            $chargeId = $fee === 0 ? null : Database::insert('transactions', $base + [
                'reference' => Sequence::reference('CHG'), 'type' => 'charge', 'amount' => Money::decimal($fee), 'notes' => 'Withdrawal fee, request ' . $request['request_no'], 'idempotency_key' => "withdrawal-fee:$id",
            ]);
            Database::insert('withdrawals', [
                'request_id' => $id, 'transaction_id' => $transactionId, 'charge_transaction_id' => $chargeId, 'member_id' => $memberId,
                'gross_amount' => Money::decimal($gross), 'charge_amount' => Money::decimal($fee), 'net_amount' => Money::decimal($net),
                'processed_by' => Auth::id(), 'completed_at' => $now,
            ]);
            Database::update('withdrawal_requests', ['status' => 'completed'], 'id=?', [$id]);
            Database::update('member_accounts', [
                'total_withdrawals' => Money::decimal(Money::minor($account['total_withdrawals']) + $net),
                'total_charges' => Money::decimal(Money::minor($account['total_charges']) + $fee),
                'balance' => Money::decimal($balance - $gross), 'updated_at' => $now,
            ], 'member_id=?', [$memberId]);
            ReceiptService::issue($transactionId);
            $transaction = Transaction::find($transactionId);
            Audit::log('withdrawal.completed', "Paid out {$request['request_no']}: " . Money::format($net) . " to {$account['full_name']}", 'transaction', $transactionId,
                ['balance' => $account['balance']], ['balance' => Money::decimal($balance - $gross), 'fee' => Money::decimal($fee)]);
            NotificationService::member($memberId, 'withdrawal_completed', [
                'amount' => Money::format($gross), 'net_amount' => Money::format($net), 'balance' => Money::format($balance - $gross), 'reference' => $transaction['reference'],
            ], "wpaid:$id", '/my/withdrawals');
            return $transactionId;
        });
    }

    /** Applies an authorized charge outside a withdrawal (a replacement passbook, for example). */
    public static function charge(int $memberId, int $amount, string $reason, string $once): int
    {
        return Database::transaction(static function () use ($memberId, $amount, $reason, $once): int {
            $account = Database::one('SELECT a.*, m.member_no, m.full_name FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE a.member_id=? FOR UPDATE', [$memberId]);
            $existing = Database::value('SELECT id FROM transactions WHERE idempotency_key=?', [$once]);
            if ($existing) {
                return (int) $existing;
            }
            if ($amount > self::available($memberId)) {
                throw new RuleException('The charge is more than the available balance.', ['charge_amount' => 'At most ' . Money::format(self::available($memberId)) . '.']);
            }
            $now = Clock::now();
            $id = Database::insert('transactions', [
                'reference' => Sequence::reference('CHG'), 'type' => 'charge', 'member_id' => $memberId, 'member_no' => $account['member_no'], 'member_name' => $account['full_name'],
                'amount' => Money::decimal($amount), 'transaction_date' => $now, 'status' => 'approved', 'recorded_by' => Auth::id(), 'approved_by' => Auth::id(), 'approved_at' => $now,
                'notes' => $reason, 'idempotency_key' => $once, 'created_at' => $now,
            ]);
            Database::update('member_accounts', [
                'total_charges' => Money::decimal(Money::minor($account['total_charges']) + $amount), 'balance' => Money::decimal(Money::minor($account['balance']) - $amount), 'updated_at' => $now,
            ], 'member_id=?', [$memberId]);
            Audit::log('charge.applied', 'Charged ' . Money::format($amount) . " to {$account['full_name']}: $reason", 'transaction', $id);
            return $id;
        });
    }

    /** Puts a withdrawal (with its fee) or a stand-alone charge back into the balance. */
    public static function reverse(int $transactionId, string $reason): int
    {
        return Database::transaction(static function () use ($transactionId, $reason): int {
            $transaction = Database::one("SELECT * FROM transactions WHERE id=? AND type IN ('withdrawal','charge')", [$transactionId]);
            $account = Database::one('SELECT * FROM member_accounts WHERE member_id=? FOR UPDATE', [$transaction['member_id'] ?? 0]);
            $transaction = Database::one('SELECT * FROM transactions WHERE id=? FOR UPDATE', [$transactionId]);
            if (!$account || $transaction['status'] !== 'approved') {
                throw new RuleException('Only approved transactions can be reversed.');
            }
            $withdrawal = Database::one("SELECT * FROM withdrawals WHERE (transaction_id=? OR charge_transaction_id=?) AND status='completed'", [$transactionId, $transactionId]);
            if ($transaction['type'] === 'charge' && $withdrawal) {
                throw new RuleException('This fee belongs to a withdrawal. Reverse the withdrawal and the fee goes with it.');
            }
            $amount = Money::minor($transaction['amount']);
            $isCharge = $transaction['type'] === 'charge';
            $net = $isCharge ? 0 : $amount;
            $charge = $isCharge ? $amount : 0;
            $reversalId = Transaction::postReversal($transaction, $reason);
            Database::update('transactions', ['status' => 'reversed', 'review_note' => $reason], 'id=?', [$transactionId]);
            if ($withdrawal) {
                Database::update('withdrawals', ['status' => 'reversed'], 'id=?', [$withdrawal['id']]);
                if ($withdrawal['charge_transaction_id']) {
                    $fee = Database::one('SELECT * FROM transactions WHERE id=?', [$withdrawal['charge_transaction_id']]);
                    Transaction::postReversal($fee, $reason);
                    Database::update('transactions', ['status' => 'reversed', 'review_note' => $reason], 'id=?', [$fee['id']]);
                    $charge = Money::minor($fee['amount']);
                }
            }
            Database::update('member_accounts', [
                'total_withdrawals' => Money::decimal(Money::minor($account['total_withdrawals']) - $net),
                'total_charges' => Money::decimal(Money::minor($account['total_charges']) - $charge),
                'balance' => Money::decimal(Money::minor($account['balance']) + $net + $charge), 'updated_at' => Clock::now(),
            ], 'member_id=?', [$transaction['member_id']]);
            Audit::log($transaction['type'] . '.reversed', "Reversed {$transaction['reference']} (" . Money::format($net + $charge) . " back to savings): $reason", 'transaction', $transactionId);
            return $reversalId;
        });
    }

    private static function open(int $id, string $status): array
    {
        // Lock the account before the request: the same order everywhere avoids deadlocks.
        $memberId = Database::value('SELECT member_id FROM withdrawal_requests WHERE id=?', [$id]);
        Database::one('SELECT id FROM member_accounts WHERE member_id=? FOR UPDATE', [$memberId]);
        $request = Database::one('SELECT * FROM withdrawal_requests WHERE id=? FOR UPDATE', [$id]);
        if (!$request || $request['status'] !== $status) {
            throw new RuleException('This request has already been dealt with.');
        }
        return $request;
    }

    /** The person who entered a request for a member should not also approve it. */
    private static function separateDuties(array $request): void
    {
        if ((int) $request['requested_by'] === Auth::id() && !Auth::isSuper() && !Settings::on('wd_allow_self_approval')) {
            throw new RuleException('Someone other than the person who entered this request must approve it.');
        }
    }

    private static function review(array $request, string $status, string $note): void
    {
        Database::update('withdrawal_requests', ['status' => $status, 'reviewed_by' => Auth::id(), 'reviewed_at' => Clock::now(), 'review_note' => $note === '' ? null : $note], 'id=?', [$request['id']]);
        Audit::log("withdrawal.$status", ucfirst($status) . " withdrawal {$request['request_no']} for " . money($request['amount']) . ($note === '' ? '' : ": $note"), 'withdrawal_request', (int) $request['id']);
    }
}
