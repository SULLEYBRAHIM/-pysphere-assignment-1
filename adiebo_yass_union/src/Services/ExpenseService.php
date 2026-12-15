<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;
use Ayu\Core\Money;

/**
 * Expense workflow: request -> approval(s) by officers other than the requester
 * -> disbursement by an officer who did not approve it, which posts to the ledger.
 */
final class ExpenseService extends Service
{
    /** @param array{fund_id:int,payee:string,description:string,amount:int,welfare_event_id?:?int} $d */
    public function request(array $d, int $userId): int
    {
        $this->actor($userId, 'expenses.request');
        if ($d['amount'] <= 0) {
            throw new DomainException('Enter an amount greater than zero.');
        }
        if (!$this->db->value('SELECT id FROM funds WHERE id = ? AND active = 1', [$d['fund_id']])) {
            throw new DomainException('Choose a valid fund.');
        }
        $id = $this->db->insert('expenses', [
            'fund_id' => $d['fund_id'], 'payee' => $d['payee'], 'description' => $d['description'],
            'amount' => Money::toDecimal($d['amount']), 'welfare_event_id' => $d['welfare_event_id'] ?? null,
            'requested_by' => $userId,
        ]);
        $this->audit($userId, 'expense.requested', 'expense', $id, ['amount' => Money::toDecimal($d['amount'])]);
        return $id;
    }

    public function requiredApprovals(): int
    {
        return max(1, min(3, (int) $this->app->settings->get('expense_approvals_required')));
    }

    public function decide(int $expenseId, string $decision, ?string $note, int $userId): string
    {
        $this->actor($userId, 'expenses.approve');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Invalid decision.');
        }
        if ($decision === 'rejected' && mb_strlen((string) $note) < 5) {
            throw new DomainException('Explain why the request is rejected.');
        }
        $status = $this->db->transaction(function () use ($expenseId, $decision, $note, $userId): string {
            $e = $this->db->one('SELECT * FROM expenses WHERE id = ? FOR UPDATE', [$expenseId]);
            if (!$e || $e['status'] !== 'pending') {
                throw new DomainException('This request is no longer pending.');
            }
            if ((int) $e['requested_by'] === $userId) {
                throw new DomainException('You cannot approve or reject your own request.');
            }
            if ($this->db->value('SELECT id FROM expense_approvals WHERE expense_id = ? AND approver_id = ?', [$expenseId, $userId])) {
                throw new DomainException('You have already recorded a decision on this request.');
            }
            $this->db->insert('expense_approvals', [
                'expense_id' => $expenseId, 'approver_id' => $userId, 'decision' => $decision,
                'note' => $note ? mb_substr($note, 0, 255) : null,
            ]);
            $newStatus = 'pending';
            if ($decision === 'rejected') {
                $newStatus = 'rejected';
            } else {
                $approvals = (int) $this->db->value("SELECT COUNT(*) FROM expense_approvals WHERE expense_id = ? AND decision = 'approved'", [$expenseId]);
                if ($approvals >= $this->requiredApprovals()) {
                    $newStatus = 'approved';
                }
            }
            if ($newStatus !== 'pending') {
                $this->db->update('expenses', ['status' => $newStatus], 'id = ?', [$expenseId]);
            }
            return $newStatus;
        });
        $this->audit($userId, 'expense.' . $decision, 'expense', $expenseId, ['resulting_status' => $status]);
        return $status;
    }

    /** @param array{method:string,reference:string,paid_on:string} $d */
    public function pay(int $expenseId, array $d, int $userId): void
    {
        $this->actor($userId, 'expenses.pay');
        if (!isset(LedgerService::METHOD_ACCOUNTS[$d['method']])) {
            throw new DomainException('Choose a valid payment method.');
        }
        $this->db->transaction(function () use ($expenseId, $d, $userId) {
            $e = $this->db->one(
                'SELECT e.*, f.expense_account_code FROM expenses e JOIN funds f ON f.id = e.fund_id WHERE e.id = ? FOR UPDATE',
                [$expenseId]
            );
            if (!$e || $e['status'] !== 'approved') {
                throw new DomainException('Only approved expenses can be paid.');
            }
            if ($this->db->value("SELECT id FROM expense_approvals WHERE expense_id = ? AND approver_id = ? AND decision = 'approved'", [$expenseId, $userId])) {
                throw new DomainException('You approved this expense, so another officer must disburse it.');
            }
            $amount = Money::toPesewas($e['amount']);
            $cashAccount = LedgerService::METHOD_ACCOUNTS[$d['method']];
            $available = $this->app->service(LedgerService::class)->balance($cashAccount);
            if ($available < $amount) {
                throw new DomainException('The ledger balance of the selected account (' . money(Money::toDecimal($available)) . ') is lower than this payment.');
            }
            $entry = $this->app->service(LedgerService::class)->post(
                $d['paid_on'],
                'Expense paid to ' . $e['payee'] . ': ' . mb_substr($e['description'], 0, 120),
                'expense', $expenseId,
                [
                    ['account' => $e['expense_account_code'], 'debit' => $amount, 'fund_id' => (int) $e['fund_id']],
                    ['account' => $cashAccount, 'credit' => $amount, 'fund_id' => (int) $e['fund_id']],
                ],
                $userId
            );
            $this->db->update('expenses', [
                'status' => 'paid', 'paid_by' => $userId, 'paid_at' => date('Y-m-d H:i:s'),
                'paid_on' => $d['paid_on'], 'paid_method' => $d['method'],
                'paid_reference' => $d['reference'], 'journal_entry_id' => $entry,
            ], 'id = ?', [$expenseId]);
        });
        $this->audit($userId, 'expense.paid', 'expense', $expenseId, ['method' => $d['method'], 'reference' => $d['reference']]);
    }

    public function cancel(int $expenseId, int $userId): void
    {
        $this->actor($userId, 'expenses.request');
        $e = $this->db->one('SELECT requested_by, status FROM expenses WHERE id = ?', [$expenseId]);
        if (!$e || !in_array($e['status'], ['pending', 'approved'], true)) {
            throw new DomainException('Only unpaid requests can be cancelled.');
        }
        $role = $this->db->value('SELECT role FROM users WHERE id = ?', [$userId]);
        if ((int) $e['requested_by'] !== $userId && $role !== 'admin') {
            throw new DomainException('Only the requester or the administrator can cancel this request.');
        }
        $this->db->update('expenses', ['status' => 'cancelled'], 'id = ?', [$expenseId]);
        $this->audit($userId, 'expense.cancelled', 'expense', $expenseId);
    }
}
