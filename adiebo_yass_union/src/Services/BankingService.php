<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;
use Ayu\Core\Money;

/** Bank / mobile money statements, CSV import, matching and reconciliation. */
final class BankingService extends Service
{
    public function addAccount(array $d, int $userId): int
    {
        $this->actor($userId, 'banking.manage');
        if (!in_array($d['ledger_account_code'], ['1100', '1200'], true)) {
            throw new DomainException('Choose bank or mobile money as the ledger account.');
        }
        $id = $this->db->insert('bank_accounts', [
            'label' => $d['label'], 'institution' => $d['institution'],
            'account_last4' => $d['account_last4'], 'ledger_account_code' => $d['ledger_account_code'],
            'opening_balance' => Money::toDecimal($d['opening_balance'] ?? 0),
        ]);
        $this->audit($userId, 'bank_account.created', 'bank_account', $id);
        return $id;
    }

    public function addTransaction(array $d, int $userId): int
    {
        $this->actor($userId, 'banking.manage');
        if (!in_array($d['direction'], ['credit', 'debit'], true) || $d['amount'] <= 0) {
            throw new DomainException('Enter a valid direction and amount.');
        }
        if (!$this->db->value('SELECT id FROM bank_accounts WHERE id = ? AND active = 1', [$d['bank_account_id']])) {
            throw new DomainException('Choose an active account.');
        }
        $id = $this->db->insert('bank_transactions', [
            'bank_account_id' => $d['bank_account_id'], 'txn_date' => $d['txn_date'],
            'direction' => $d['direction'], 'amount' => Money::toDecimal($d['amount']),
            'reference_no' => $d['reference_no'], 'description' => $d['description'] ?? null,
            'entered_by' => $userId,
        ]);
        $this->audit($userId, 'bank_txn.created', 'bank_transaction', $id);
        return $id;
    }

    /**
     * Import a statement CSV with columns: date, reference, description, amount
     * (positive = credit, negative = debit). A header row is skipped. Duplicate
     * references are skipped, not failed.
     * @return array{imported:int, skipped:int, errors:list<string>}
     */
    public function importCsv(int $accountId, string $path, int $userId): array
    {
        $this->actor($userId, 'banking.manage');
        if (!$this->db->value('SELECT id FROM bank_accounts WHERE id = ? AND active = 1', [$accountId])) {
            throw new DomainException('Choose an active account.');
        }
        $fh = fopen($path, 'r');
        if (!$fh) {
            throw new DomainException('Could not read the uploaded file.');
        }
        $result = ['imported' => 0, 'skipped' => 0, 'errors' => []];
        $line = 0;
        $this->db->transaction(function () use ($fh, $accountId, $userId, &$result, &$line) {
            while (($row = fgetcsv($fh)) !== false) {
                $line++;
                if ($line > 5000) {
                    $result['errors'][] = 'Stopped after 5,000 lines.';
                    break;
                }
                $row = array_map(static fn ($v) => trim((string) $v, " \t\n\r\0\x0B\xEF\xBB\xBF"), $row);
                if (count($row) < 4 || $row[0] === '') {
                    continue;
                }
                $date = $this->parseDate($row[0]);
                if ($date === null) {
                    if ($line > 1) {
                        $result['errors'][] = "Line $line: unreadable date '{$row[0]}'.";
                    }
                    continue;
                }
                $raw = str_replace([',', ' '], '', $row[3]);
                $negative = str_starts_with($raw, '-') || (str_starts_with($raw, '(') && str_ends_with($raw, ')'));
                $amount = Money::parse(trim($raw, '-()+'));
                if ($amount === null || $amount === 0 || $row[1] === '') {
                    $result['errors'][] = "Line $line: missing reference or invalid amount.";
                    continue;
                }
                $exists = $this->db->value('SELECT id FROM bank_transactions WHERE bank_account_id = ? AND reference_no = ?', [$accountId, $row[1]]);
                if ($exists) {
                    $result['skipped']++;
                    continue;
                }
                $this->db->insert('bank_transactions', [
                    'bank_account_id' => $accountId, 'txn_date' => $date,
                    'direction' => $negative ? 'debit' : 'credit', 'amount' => Money::toDecimal($amount),
                    'reference_no' => mb_substr($row[1], 0, 100), 'description' => mb_substr($row[2], 0, 255) ?: null,
                    'entered_by' => $userId,
                ]);
                $result['imported']++;
            }
        });
        fclose($fh);
        $this->audit($userId, 'bank_statement.imported', 'bank_account', $accountId, $result);
        return $result;
    }

    private function parseDate(string $value): ?string
    {
        foreach (['!Y-m-d', '!d/m/Y', '!d-m-Y', '!d.m.Y', '!Y/m/d'] as $fmt) {
            $d = \DateTimeImmutable::createFromFormat($fmt, $value);
            if ($d && $d->format(ltrim($fmt, '!')) === $value) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    public function match(int $txnId, ?int $paymentId, ?int $expenseId, int $userId): void
    {
        $this->actor($userId, 'banking.manage');
        if (($paymentId === null) === ($expenseId === null)) {
            throw new DomainException('Choose either a payment or an expense to match.');
        }
        $this->db->transaction(function () use ($txnId, $paymentId, $expenseId, $userId) {
            $t = $this->db->one(
                'SELECT t.*, a.ledger_account_code FROM bank_transactions t JOIN bank_accounts a ON a.id = t.bank_account_id WHERE t.id = ? FOR UPDATE',
                [$txnId]
            );
            if (!$t) {
                throw new DomainException('Bank transaction not found.');
            }
            if ($this->db->value('SELECT id FROM bank_matches WHERE bank_transaction_id = ?', [$txnId])) {
                throw new DomainException('This bank transaction is already matched.');
            }
            $expectedMethod = $t['ledger_account_code'] === '1100' ? 'momo' : 'bank';
            if ($paymentId !== null) {
                $p = $this->db->one('SELECT amount, status, method FROM payments WHERE id = ? FOR UPDATE', [$paymentId]);
                if (!$p || $p['status'] !== 'confirmed' || $t['direction'] !== 'credit') {
                    throw new DomainException('Only a confirmed payment can be matched to a credit.');
                }
                if ($p['method'] !== $expectedMethod) {
                    throw new DomainException('The payment method does not match this account type.');
                }
                $amount = $p['amount'];
            } else {
                $x = $this->db->one('SELECT amount, status, paid_method FROM expenses WHERE id = ? FOR UPDATE', [$expenseId]);
                if (!$x || $x['status'] !== 'paid' || $t['direction'] !== 'debit') {
                    throw new DomainException('Only a paid expense can be matched to a debit.');
                }
                if ($x['paid_method'] !== $expectedMethod) {
                    throw new DomainException('The expense payment method does not match this account type.');
                }
                $amount = $x['amount'];
            }
            if (Money::toPesewas($amount) !== Money::toPesewas($t['amount'])) {
                throw new DomainException('Amounts differ: the bank shows ' . money($t['amount']) . ' but the record is ' . money($amount) . '.');
            }
            $this->db->insert('bank_matches', [
                'bank_transaction_id' => $txnId, 'payment_id' => $paymentId,
                'expense_id' => $expenseId, 'matched_by' => $userId,
            ]);
        });
        $this->audit($userId, 'bank_txn.matched', 'bank_transaction', $txnId, ['payment_id' => $paymentId, 'expense_id' => $expenseId]);
    }

    public function unmatch(int $txnId, int $userId): void
    {
        $this->actor($userId, 'banking.manage');
        $n = $this->db->run('DELETE FROM bank_matches WHERE bank_transaction_id = ?', [$txnId])->rowCount();
        if ($n === 0) {
            throw new DomainException('This transaction is not matched.');
        }
        $this->audit($userId, 'bank_txn.unmatched', 'bank_transaction', $txnId);
    }

    /** Statement balance vs. matched items, per account. */
    public function reconciliation(int $accountId): array
    {
        $a = $this->db->one('SELECT * FROM bank_accounts WHERE id = ?', [$accountId]);
        if (!$a) {
            throw new DomainException('Account not found.');
        }
        $t = $this->db->one(
            "SELECT
                COALESCE(SUM(CASE WHEN direction='credit' THEN amount ELSE -amount END), 0) AS net,
                COALESCE(SUM(CASE WHEN bm.id IS NULL AND direction='credit' THEN amount END), 0) AS unmatched_credits,
                COALESCE(SUM(CASE WHEN bm.id IS NULL AND direction='debit' THEN amount END), 0) AS unmatched_debits,
                COUNT(*) AS line_count, SUM(bm.id IS NULL) AS unmatched_lines
             FROM bank_transactions t LEFT JOIN bank_matches bm ON bm.bank_transaction_id = t.id
             WHERE t.bank_account_id = ?",
            [$accountId]
        );
        $method = $a['ledger_account_code'] === '1100' ? 'momo' : 'bank';
        $unbankedPayments = $this->db->value(
            "SELECT COALESCE(SUM(p.amount),0) FROM payments p LEFT JOIN bank_matches bm ON bm.payment_id = p.id
             WHERE p.status = 'confirmed' AND p.method = ? AND bm.id IS NULL",
            [$method]
        );
        $unbankedExpenses = $this->db->value(
            "SELECT COALESCE(SUM(e.amount),0) FROM expenses e LEFT JOIN bank_matches bm ON bm.expense_id = e.id
             WHERE e.status = 'paid' AND e.paid_method = ? AND bm.id IS NULL",
            [$method]
        );
        $statement = Money::toPesewas($a['opening_balance']) + Money::toPesewas($t['net']);
        return [
            'account' => $a,
            'statement_balance' => $statement,
            'ledger_balance' => $this->app->service(LedgerService::class)->balance($a['ledger_account_code']),
            'unmatched_credits' => Money::toPesewas($t['unmatched_credits']),
            'unmatched_debits' => Money::toPesewas($t['unmatched_debits']),
            'unbanked_payments' => Money::toPesewas($unbankedPayments),
            'unbanked_expenses' => Money::toPesewas($unbankedExpenses),
            'lines' => (int) $t['line_count'],
            'unmatched_lines' => (int) $t['unmatched_lines'],
        ];
    }
}
