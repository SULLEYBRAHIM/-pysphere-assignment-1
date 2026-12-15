<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;
use Ayu\Core\Money;

/**
 * Payment lifecycle: record (pending) -> confirm or reject by a different user.
 * Confirmation assigns a sequential receipt number and posts the ledger entry.
 */
final class PaymentService extends Service
{
    public const METHODS = ['cash' => 'Cash', 'momo' => 'Mobile money', 'bank' => 'Bank transfer'];

    /** @param array{obligation_id:int,amount:int,method:string,reference_no:string,paid_on:string,notes?:?string} $d */
    public function record(array $d, int $userId): int
    {
        $this->actor($userId, 'payments.record');
        if (!isset(self::METHODS[$d['method']])) {
            throw new DomainException('Choose a valid payment method.');
        }
        if ($d['amount'] <= 0) {
            throw new DomainException('Enter an amount greater than zero.');
        }
        if (strtotime($d['paid_on']) > strtotime('today 23:59:59')) {
            throw new DomainException('The payment date cannot be in the future.');
        }

        $id = $this->db->transaction(function () use ($d, $userId): int {
            $o = $this->db->one(
                'SELECT o.id, o.status, c.status AS campaign_status
                 FROM obligations o JOIN campaigns c ON c.id = o.campaign_id
                 WHERE o.id = ? FOR UPDATE',
                [$d['obligation_id']]
            );
            if (!$o) {
                throw new DomainException('Obligation not found.');
            }
            if ($o['status'] !== 'open') {
                throw new DomainException('This obligation has been waived.');
            }
            if ($o['campaign_status'] !== 'active') {
                throw new DomainException('The campaign is closed. Reopen it before recording payments.');
            }
            $existing = $this->db->one('SELECT receipt_no, status FROM payments WHERE reference_no = ?', [$d['reference_no']]);
            if ($existing) {
                throw new DomainException('Reference ' . $d['reference_no'] . ' is already on file'
                    . ($existing['receipt_no'] ? ' (receipt ' . $existing['receipt_no'] . ')' : ' (' . $existing['status'] . ')')
                    . '. Each MoMo ID, slip or cash book number can be used once.');
            }
            $pos = $this->app->service(CampaignService::class)->position($d['obligation_id']);
            if ($d['amount'] > $pos['outstanding']) {
                throw new DomainException('The amount exceeds the outstanding balance of ' . money(Money::toDecimal($pos['outstanding'])) . ' (pending payments included).');
            }
            return $this->db->insert('payments', [
                'obligation_id' => $d['obligation_id'],
                'amount'        => Money::toDecimal($d['amount']),
                'method'        => $d['method'],
                'reference_no'  => $d['reference_no'],
                'paid_on'       => $d['paid_on'],
                'notes'         => $d['notes'] ?? null,
                'recorded_by'   => $userId,
            ]);
        });
        $this->audit($userId, 'payment.recorded', 'payment', $id, ['amount' => Money::toDecimal($d['amount']), 'method' => $d['method'], 'reference' => $d['reference_no']]);
        return $id;
    }

    public function confirm(int $paymentId, int $userId): string
    {
        $this->actor($userId, 'payments.review');
        $receipt = $this->db->transaction(function () use ($paymentId, $userId): string {
            $p = $this->lockPending($paymentId, $userId);
            $pos = $this->app->service(CampaignService::class)->position((int) $p['obligation_id']);
            if ($pos['confirmed'] + Money::toPesewas($p['amount']) > $pos['due']) {
                throw new DomainException('Confirming this payment would exceed the amount due.');
            }
            $year = date('Y');
            $seq = $this->db->nextSequence('receipt-' . $year);
            $receipt = sprintf('%s-%s-%06d', $this->app->settings->get('receipt_prefix') ?: 'AYU', $year, $seq);

            $amount = Money::toPesewas($p['amount']);
            $entry = $this->app->service(LedgerService::class)->post(
                $p['paid_on'],
                "Contribution received: {$p['reference_no']} ({$p['campaign_title']})",
                'payment',
                $paymentId,
                [
                    ['account' => LedgerService::METHOD_ACCOUNTS[$p['method']], 'debit' => $amount, 'fund_id' => (int) $p['fund_id']],
                    ['account' => $p['credit_account_code'], 'credit' => $amount, 'fund_id' => (int) $p['fund_id']],
                ],
                $userId
            );
            $this->db->update('payments', [
                'status' => 'confirmed', 'receipt_no' => $receipt, 'reviewed_by' => $userId,
                'reviewed_at' => date('Y-m-d H:i:s'), 'journal_entry_id' => $entry,
            ], 'id = ?', [$paymentId]);
            return $receipt;
        });
        $this->audit($userId, 'payment.confirmed', 'payment', $paymentId, ['receipt' => $receipt]);
        return $receipt;
    }

    public function reject(int $paymentId, string $note, int $userId): void
    {
        $this->actor($userId, 'payments.review');
        if (mb_strlen($note) < 5) {
            throw new DomainException('Explain why the payment is rejected.');
        }
        $this->db->transaction(function () use ($paymentId, $note, $userId) {
            $this->lockPending($paymentId, $userId);
            $this->db->update('payments', [
                'status' => 'rejected', 'reviewed_by' => $userId,
                'reviewed_at' => date('Y-m-d H:i:s'), 'review_note' => mb_substr($note, 0, 255),
            ], 'id = ?', [$paymentId]);
        });
        $this->audit($userId, 'payment.rejected', 'payment', $paymentId, ['note' => $note]);
    }

    private function lockPending(int $paymentId, int $userId): array
    {
        $p = $this->db->one(
            'SELECT p.*, c.title AS campaign_title, c.fund_id, f.credit_account_code
             FROM payments p
             JOIN obligations o ON o.id = p.obligation_id
             JOIN campaigns c ON c.id = o.campaign_id
             JOIN funds f ON f.id = c.fund_id
             WHERE p.id = ? FOR UPDATE',
            [$paymentId]
        );
        if (!$p || $p['status'] !== 'pending') {
            throw new DomainException('This payment is no longer pending.');
        }
        if ((int) $p['recorded_by'] === $userId) {
            throw new DomainException('You recorded this payment, so another officer must review it.');
        }
        return $p;
    }
}
