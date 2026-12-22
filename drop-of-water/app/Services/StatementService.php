<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Core\RuleException;

/** Member account statements: opening balance, every movement, closing balance. */
final class StatementService
{
    public const PERIODS = ['daily' => 'Daily', 'weekly' => 'Weekly', 'monthly' => 'Monthly', 'yearly' => 'Yearly', 'custom' => 'Custom dates'];

    /** The period of the chosen kind that contains $date. @return array{string,string} */
    public static function range(string $period, string $date, ?string $from = null, ?string $to = null): array
    {
        switch ($period) {
            case 'daily':
                return [$date, $date];
            case 'weekly':
                $monday = Dates::add($date, 1 - Dates::weekday($date));
                return [$monday, Dates::add($monday, 6)];
            case 'yearly':
                return [substr($date, 0, 4) . '-01-01', substr($date, 0, 4) . '-12-31'];
            case 'custom':
                if (!$from || !$to || $from > $to) {
                    throw new RuleException('Choose a start date and an end date that comes after it.');
                }
                return [$from, $to];
            default:
                $first = substr($date, 0, 8) . '01';
                return [$first, Dates::add(Dates::addMonths($first, 1), -1)];
        }
    }

    /**
     * Money in, money out and the running balance. Reversed entries stay on the
     * statement, cancelled by their reversal line, so the history is complete.
     */
    public static function build(int $memberId, string $from, string $to): array
    {
        $rows = Database::all("SELECT t.*, o.type AS original_type, o.reference AS original_reference, pm.name AS method_name
            FROM transactions t LEFT JOIN transactions o ON o.id=t.reversal_of LEFT JOIN payment_methods pm ON pm.id=t.payment_method_id
            WHERE t.member_id=? AND t.status IN ('approved','reversed') AND t.transaction_date<=? ORDER BY t.transaction_date, t.id", [$memberId, "$to 23:59:59"]);
        $balance = $opening = $in = $out = 0;
        $lines = [];
        foreach ($rows as $row) {
            $amount = Money::minor($row['amount']);
            $credit = $row['type'] === 'contribution' || ($row['type'] === 'reversal' && $row['original_type'] !== 'contribution');
            $balance += $credit ? $amount : -$amount;
            if ($row['transaction_date'] < "$from 00:00:00") {
                $opening = $balance;
                continue;
            }
            $credit ? $in += $amount : $out += $amount;
            $lines[] = [
                'date' => $row['transaction_date'], 'reference' => $row['reference'], 'description' => self::describe($row),
                'in' => $credit ? $amount : null, 'out' => $credit ? null : $amount, 'balance' => $balance,
            ];
        }
        return ['from' => $from, 'to' => $to, 'opening' => $opening, 'in' => $in, 'out' => $out, 'closing' => $opening + $in - $out, 'lines' => $lines];
    }

    private static function describe(array $row): string
    {
        switch ($row['type']) {
            case 'contribution':
                return 'Contribution, ' . $row['method_name'] . ($row['days_covered'] ? ', ' . plural((int) $row['days_covered'], 'day') . ' to ' . fdate($row['new_expiry']) : ', held as credit') . ($row['status'] === 'reversed' ? ' (later reversed)' : '');
            case 'withdrawal':
                return 'Withdrawal, ' . $row['method_name'] . ($row['status'] === 'reversed' ? ' (later reversed)' : '');
            case 'charge':
                return 'Charge: ' . $row['notes'];
            default:
                return "Reversal of {$row['original_reference']}: {$row['notes']}";
        }
    }

    public static function table(array $statement): array
    {
        $format = static fn (?int $v) => $v === null ? '' : Money::format($v);
        $rows = [['date' => fdate($statement['from']), 'reference' => '', 'description' => 'Opening balance', 'in' => '', 'out' => '', 'balance' => Money::format($statement['opening'])]];
        foreach ($statement['lines'] as $line) {
            $rows[] = ['date' => fdatetime($line['date']), 'reference' => $line['reference'], 'description' => $line['description'], 'in' => $format($line['in']), 'out' => $format($line['out']), 'balance' => $format($line['balance'])];
        }
        return [
            'columns' => ['date' => ['label' => 'Date'], 'reference' => ['label' => 'Reference'], 'description' => ['label' => 'Description'], 'in' => ['label' => 'Money in', 'align' => 'R'], 'out' => ['label' => 'Money out', 'align' => 'R'], 'balance' => ['label' => 'Balance', 'align' => 'R']],
            'rows' => $rows,
            'totals' => ['date' => fdate($statement['to']), 'description' => 'Closing balance', 'in' => Money::format($statement['in']), 'out' => Money::format($statement['out']), 'balance' => Money::format($statement['closing'])],
        ];
    }

    public static function pdf(array $member, array $statement): string
    {
        $pdf = new PdfDocument('P', 'A4', 'Account statement', "{$member['full_name']}  ·  {$member['member_no']}\n" . fdate($statement['from']) . ' to ' . fdate($statement['to'])
            . '  ·  Paid up to ' . fdate($member['covered_until']) . '  ·  Next payment ' . fdate($member['next_payment_date']));
        $pdf->AddPage();
        $table = self::table($statement);
        $pdf->table($table['columns'], $table['rows'], $table['totals']);
        return $pdf->Output('S');
    }
}
