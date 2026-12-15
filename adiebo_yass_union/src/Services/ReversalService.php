<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;

/** Two-person reversal of confirmed payments with an offsetting journal entry. */
final class ReversalService extends Service
{
    public function request(int $paymentId, string $reason, int $userId): int
    {
        $this->actor($userId, 'reversals.request');
        if (mb_strlen($reason) < 10) {
            throw new DomainException('Describe the reason for the reversal (at least 10 characters).');
        }
        $id = $this->db->transaction(function () use ($paymentId, $reason, $userId): int {
            $status = $this->db->value('SELECT status FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
            if ($status !== 'confirmed') {
                throw new DomainException('Only confirmed payments can be reversed.');
            }
            if ($this->db->value("SELECT id FROM payment_reversals WHERE payment_id = ? AND status = 'pending'", [$paymentId])) {
                throw new DomainException('A reversal request for this payment is already waiting for review.');
            }
            if ($this->db->value('SELECT id FROM bank_matches WHERE payment_id = ?', [$paymentId])) {
                throw new DomainException('This payment is matched to a bank transaction. Remove the bank match first.');
            }
            return $this->db->insert('payment_reversals', [
                'payment_id' => $paymentId, 'reason' => $reason, 'requested_by' => $userId,
            ]);
        });
        $this->audit($userId, 'reversal.requested', 'payment', $paymentId, ['request_id' => $id]);
        return $id;
    }

    public function review(int $requestId, string $decision, ?string $note, int $userId): void
    {
        $this->actor($userId, 'reversals.review');
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new DomainException('Invalid decision.');
        }
        $this->db->transaction(function () use ($requestId, $decision, $note, $userId) {
            $r = $this->db->one(
                'SELECT r.*, p.status AS payment_status, p.journal_entry_id AS payment_entry, p.reference_no
                 FROM payment_reversals r JOIN payments p ON p.id = r.payment_id
                 WHERE r.id = ? FOR UPDATE',
                [$requestId]
            );
            if (!$r || $r['status'] !== 'pending') {
                throw new DomainException('This request has already been reviewed.');
            }
            if ((int) $r['requested_by'] === $userId) {
                throw new DomainException('You requested this reversal, so another officer must review it.');
            }
            $entry = null;
            if ($decision === 'approved') {
                if ($r['payment_status'] !== 'confirmed' || !$r['payment_entry']) {
                    throw new DomainException('The payment is no longer confirmed.');
                }
                if ($this->db->value('SELECT id FROM bank_matches WHERE payment_id = ?', [$r['payment_id']])) {
                    throw new DomainException('The payment was matched to a bank transaction after the request. Remove the match first.');
                }
                $entry = $this->app->service(LedgerService::class)->reverse(
                    (int) $r['payment_entry'], date('Y-m-d'),
                    'Reversal of payment ' . $r['reference_no'], 'reversal', $requestId, $userId
                );
                $this->db->update('payments', ['status' => 'reversed'], 'id = ?', [$r['payment_id']]);
            }
            $this->db->update('payment_reversals', [
                'status' => $decision, 'reviewed_by' => $userId, 'reviewed_at' => date('Y-m-d H:i:s'),
                'review_note' => $note ? mb_substr($note, 0, 255) : null, 'journal_entry_id' => $entry,
            ], 'id = ?', [$requestId]);
        });
        $this->audit($userId, 'reversal.' . $decision, 'payment_reversal', $requestId);
    }
}
