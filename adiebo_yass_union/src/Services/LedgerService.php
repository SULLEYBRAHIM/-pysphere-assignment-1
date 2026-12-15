<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;
use Ayu\Core\Money;

/**
 * Double-entry ledger. Every financial event posts a balanced journal entry;
 * corrections post a mirror-image entry rather than editing history.
 */
final class LedgerService extends Service
{
    public const METHOD_ACCOUNTS = ['cash' => '1000', 'momo' => '1100', 'bank' => '1200'];

    /**
     * @param list<array{account:string, debit?:int, credit?:int, fund_id?:int|null}> $lines amounts in pesewas
     */
    public function post(string $date, string $memo, string $sourceType, ?int $sourceId, array $lines, int $userId): int
    {
        $debits = 0;
        $credits = 0;
        foreach ($lines as $line) {
            $d = $line['debit'] ?? 0;
            $c = $line['credit'] ?? 0;
            if ($d < 0 || $c < 0 || ($d > 0 && $c > 0) || $d + $c === 0) {
                throw new DomainException('Invalid journal line.');
            }
            $debits += $d;
            $credits += $c;
        }
        if (count($lines) < 2 || $debits !== $credits) {
            throw new DomainException('Journal entry does not balance.');
        }

        return $this->db->transaction(function () use ($date, $memo, $sourceType, $sourceId, $lines, $userId): int {
            $entryId = $this->db->insert('journal_entries', [
                'entry_date'  => $date,
                'memo'        => mb_substr($memo, 0, 255),
                'source_type' => $sourceType,
                'source_id'   => $sourceId,
                'created_by'  => $userId,
            ]);
            foreach ($lines as $line) {
                $this->db->insert('journal_lines', [
                    'entry_id'     => $entryId,
                    'account_code' => $line['account'],
                    'fund_id'      => $line['fund_id'] ?? null,
                    'debit'        => Money::toDecimal($line['debit'] ?? 0),
                    'credit'       => Money::toDecimal($line['credit'] ?? 0),
                ]);
            }
            return $entryId;
        });
    }

    /** Post the mirror image of an existing entry. */
    public function reverse(int $entryId, string $date, string $memo, string $sourceType, int $sourceId, int $userId): int
    {
        $lines = $this->db->all('SELECT account_code, fund_id, debit, credit FROM journal_lines WHERE entry_id = ?', [$entryId]);
        if (!$lines) {
            throw new DomainException('Original journal entry not found.');
        }
        $mirror = array_map(static fn (array $l) => [
            'account' => $l['account_code'],
            'fund_id' => $l['fund_id'] !== null ? (int) $l['fund_id'] : null,
            'debit'   => Money::toPesewas($l['credit']),
            'credit'  => Money::toPesewas($l['debit']),
        ], $lines);
        return $this->post($date, $memo, $sourceType, $sourceId, $mirror, $userId);
    }

    /** @return list<array{code:string,name:string,type:string,debit:string,credit:string,balance:int}> */
    public function trialBalance(?string $from = null, ?string $to = null): array
    {
        $where = [];
        $params = [];
        if ($from) {
            $where[] = 'je.entry_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $where[] = 'je.entry_date <= ?';
            $params[] = $to;
        }
        $cond = $where ? 'AND ' . implode(' AND ', $where) : '';
        $rows = $this->db->all(
            "SELECT a.code, a.name, a.type,
                    COALESCE(SUM(t.debit), 0) AS debit, COALESCE(SUM(t.credit), 0) AS credit
             FROM accounts a
             LEFT JOIN (
                SELECT jl.account_code, jl.debit, jl.credit
                FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id
                WHERE 1 = 1 $cond
             ) t ON t.account_code = a.code
             GROUP BY a.code, a.name, a.type
             ORDER BY a.code",
            $params
        );
        foreach ($rows as &$row) {
            $row['balance'] = Money::toPesewas($row['debit']) - Money::toPesewas($row['credit']);
        }
        return $rows;
    }

    /** Net debit balance of an account in pesewas. */
    public function balance(string $account, ?string $to = null): int
    {
        $row = $this->db->one(
            'SELECT COALESCE(SUM(jl.debit),0) d, COALESCE(SUM(jl.credit),0) c
             FROM journal_lines jl JOIN journal_entries je ON je.id = jl.entry_id
             WHERE jl.account_code = ?' . ($to ? ' AND je.entry_date <= ?' : ''),
            $to ? [$account, $to] : [$account]
        );
        return Money::toPesewas($row['d']) - Money::toPesewas($row['c']);
    }

    /** Receipts, payments and net movement per fund. */
    public function fundSummary(?string $from = null, ?string $to = null): array
    {
        $params = [];
        $cond = '';
        if ($from) {
            $cond .= ' AND je.entry_date >= ?';
            $params[] = $from;
        }
        if ($to) {
            $cond .= ' AND je.entry_date <= ?';
            $params[] = $to;
        }
        $rows = $this->db->all(
            "SELECT f.id, f.name,
                COALESCE(SUM(CASE WHEN jl.account_code = f.credit_account_code THEN jl.credit - jl.debit END), 0) AS received,
                COALESCE(SUM(CASE WHEN jl.account_code = f.expense_account_code THEN jl.debit - jl.credit END), 0) AS spent
             FROM funds f
             LEFT JOIN journal_lines jl ON jl.fund_id = f.id
             LEFT JOIN journal_entries je ON je.id = jl.entry_id
             WHERE (je.id IS NULL OR 1 = 1 $cond)
             GROUP BY f.id, f.name ORDER BY f.id",
            $params
        );
        foreach ($rows as &$row) {
            $row['net'] = Money::toPesewas($row['received']) - Money::toPesewas($row['spent']);
        }
        return $rows;
    }
}
