<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Models\Transaction;

/**
 * Every report returns the same shape, so one page, one PDF writer and one CSV
 * writer serve all of them:
 *   columns: key => [label, align, type]   type: text | money | int | date | datetime
 *   rows:    raw values                    totals: raw values for the last line
 */
final class ReportService
{
    /** slug => [title, what it answers, filters it understands] */
    public const REPORTS = [
        'daily-collections'   => ['Daily collections', 'Contributions received each day', ['dates', 'member', 'collector', 'method']],
        'weekly-collections'  => ['Weekly collections', 'Contributions received each week, Monday to Sunday', ['dates', 'member', 'collector', 'method']],
        'monthly-collections' => ['Monthly collections', 'Contributions received each month', ['dates', 'member', 'collector', 'method']],
        'annual-collections'  => ['Annual collections', 'Contributions received each year', ['dates', 'member', 'collector', 'method']],
        'member-savings'      => ['Individual member savings', 'What each member saved and withdrew in the period', ['dates', 'member', 'collector']],
        'advance'             => ['Advance contributions', 'Members paid beyond today', ['member', 'collector']],
        'overdue'             => ['Overdue contributions', 'Every unpaid day, member by member', ['member', 'collector']],
        'expiring'            => ['Expiring contributions', 'Cover that ends inside the chosen dates', ['dates', 'member', 'collector']],
        'outstanding'         => ['Outstanding contributions', 'How much each member needs to pay to catch up', ['member', 'collector']],
        'withdrawals'         => ['Withdrawals', 'Requests and payouts', ['dates', 'member', 'collector', 'method', 'request_status']],
        'collectors'          => ['Collector performance', 'Collections and arrears by collector', ['dates', 'collector']],
        'transactions'        => ['Transaction history', 'Every ledger entry', ['dates', 'member', 'collector', 'method', 'status']],
        'balances'            => ['Member account balances', 'Savings held for each member now', ['member', 'collector', 'member_status']],
        'reconciliation'      => ['Cash reconciliation', 'Cash each person should hold against cash counted', ['dates', 'collector']],
        'audit'               => ['Audit trail', 'Who did what, and when', ['dates', 'collector']],
    ];

    /** @param array{from:string,to:string,member:int,collector:int,method:int,status:string} $f */
    public static function build(string $slug, array $f): array
    {
        $report = self::{'report' . str_replace(' ', '', ucwords(str_replace('-', ' ', $slug)))}($f);
        [$title, $about, $filters] = self::REPORTS[$slug];
        $sub = [in_array('dates', $filters, true) ? fdate($f['from']) . ' to ' . fdate($f['to']) : 'As at ' . fdate(Clock::today())];
        if ($f['member']) {
            $sub[] = 'Member: ' . Database::value('SELECT full_name FROM members WHERE id=?', [$f['member']]);
        }
        if ($f['collector']) {
            $sub[] = 'Staff: ' . Database::value('SELECT full_name FROM users WHERE id=?', [$f['collector']]);
        }
        if ($f['method'] && in_array('method', $filters, true)) {
            $sub[] = 'Method: ' . Database::value('SELECT name FROM payment_methods WHERE id=?', [$f['method']]);
        }
        if ($f['status'] !== '') {
            $sub[] = 'Status: ' . $f['status'];
        }
        return $report + ['title' => $title, 'about' => $about, 'sub' => implode('  ·  ', $sub), 'totals' => []];
    }

    /** Turns raw values into display text for the page and the PDF. */
    public static function format(array $report): array
    {
        $cell = static function ($value, string $type) {
            if ($value === null || $value === '') {
                return '';
            }
            switch ($type) {
                case 'money': return money($value);
                case 'int': return number_format((int) $value);
                case 'date': return fdate((string) $value);
                case 'datetime': return fdatetime((string) $value);
                default: return (string) $value;
            }
        };
        $line = static function (array $row) use ($report, $cell) {
            $out = [];
            foreach ($report['columns'] as $key => $column) {
                $out[$key] = $cell($row[$key] ?? null, $column['type']);
            }
            return $out;
        };
        $report['rows'] = array_map($line, $report['rows']);
        if ($report['totals']) {
            $label = array_key_first($report['columns']);
            $totals = $line($report['totals']);
            $totals[$label] = 'Total';
            $report['totals'] = $totals;
        }
        return $report;
    }

    /** Raw numbers for spreadsheets. */
    public static function csv(array $report): array
    {
        $rows = [array_column($report['columns'], 'label')];
        foreach ($report['totals'] ? array_merge($report['rows'], [[array_key_first($report['columns']) => 'Total'] + $report['totals']]) : $report['rows'] as $row) {
            $rows[] = array_map(static fn ($key) => $row[$key] ?? '', array_keys($report['columns']));
        }
        return $rows;
    }

    public static function pdf(array $report): string
    {
        $report = self::format($report);
        $pdf = new PdfDocument(count($report['columns']) > 6 ? 'L' : 'P', 'A4', $report['title'] . ' report', $report['sub']);
        $pdf->AddPage();
        $pdf->table($report['columns'], $report['rows'], $report['totals']);
        return $pdf->Output('S');
    }

    // ---- building blocks ----

    private static function column(string $label, string $type = 'text'): array
    {
        return ['label' => $label, 'type' => $type, 'align' => in_array($type, ['money', 'int'], true) ? 'R' : 'L'];
    }

    private static function totals(array $rows, array $moneyKeys, array $countKeys = []): array
    {
        $totals = [];
        foreach ($moneyKeys as $key) {
            $totals[$key] = Money::decimal(array_sum(array_map(static fn ($r) => Money::minor($r[$key] ?? 0), $rows)));
        }
        foreach ($countKeys as $key) {
            $totals[$key] = array_sum(array_column($rows, $key));
        }
        return $totals;
    }

    private static function memberWhere(array $f): array
    {
        $where = ['1=1'];
        $params = [];
        if ($f['member']) {
            $where[] = 'm.id=?';
            $params[] = $f['member'];
        }
        if ($f['collector']) {
            $where[] = 'm.collector_id=?';
            $params[] = $f['collector'];
        }
        return [implode(' AND ', $where), $params];
    }

    /** Collections grouped by a period expression. The collector filter means "who recorded it". */
    private static function collections(array $f, string $group, string $label, string $type = 'text'): array
    {
        [$where, $params] = Transaction::where(['type' => 'contribution', 'status' => 'approved', 'from' => $f['from'], 'to' => $f['to'], 'member' => $f['member'], 'recorder' => $f['collector'], 'method' => $f['method']]);
        $rows = Database::all("SELECT $group AS period, COUNT(*) AS payments, COUNT(DISTINCT t.member_id) AS members, SUM(t.days_covered) AS days,
                SUM(IF(pm.slug='cash',t.amount,0)) AS cash, SUM(IF(pm.slug='momo',t.amount,0)) AS momo, SUM(IF(pm.slug NOT IN ('cash','momo'),t.amount,0)) AS bank, SUM(t.amount) AS total
            FROM transactions t JOIN members m ON m.id=t.member_id JOIN payment_methods pm ON pm.id=t.payment_method_id WHERE $where GROUP BY period ORDER BY period", $params);
        return [
            'columns' => ['period' => self::column($label, $type), 'payments' => self::column('Payments', 'int'), 'members' => self::column('Members', 'int'), 'days' => self::column('Days covered', 'int'),
                'cash' => self::column('Cash', 'money'), 'momo' => self::column('Mobile Money', 'money'), 'bank' => self::column('Bank', 'money'), 'total' => self::column('Total', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['cash', 'momo', 'bank', 'total'], ['payments', 'days']) : [],
        ];
    }

    private static function reportDailyCollections(array $f): array
    {
        return self::collections($f, 'DATE(t.transaction_date)', 'Date', 'date');
    }

    private static function reportWeeklyCollections(array $f): array
    {
        return self::collections($f, 'DATE(t.transaction_date) - INTERVAL WEEKDAY(t.transaction_date) DAY', 'Week starting', 'date');
    }

    private static function reportMonthlyCollections(array $f): array
    {
        $report = self::collections($f, "DATE_FORMAT(t.transaction_date,'%Y-%m')", 'Month');
        foreach ($report['rows'] as &$row) {
            $row['period'] = fdate($row['period'] . '-01', 'F Y');
        }
        return $report;
    }

    private static function reportAnnualCollections(array $f): array
    {
        return self::collections($f, "DATE_FORMAT(t.transaction_date,'%Y')", 'Year');
    }

    private static function reportMemberSavings(array $f): array
    {
        [$where, $params] = self::memberWhere($f);
        $rows = Database::all("SELECT m.member_no, m.full_name, COALESCE(x.payments,0) AS payments, COALESCE(x.days,0) AS days, COALESCE(x.saved,0) AS saved, COALESCE(x.withdrawn,0) AS withdrawn, COALESCE(x.charges,0) AS charges, a.balance
            FROM members m JOIN member_accounts a ON a.member_id=m.id LEFT JOIN (
                SELECT member_id, SUM(type='contribution') AS payments, SUM(IF(type='contribution',days_covered,0)) AS days, SUM(IF(type='contribution',amount,0)) AS saved, SUM(IF(type='withdrawal',amount,0)) AS withdrawn, SUM(IF(type='charge',amount,0)) AS charges
                FROM transactions WHERE status='approved' AND type<>'reversal' AND transaction_date BETWEEN ? AND ? GROUP BY member_id) x ON x.member_id=m.id
            WHERE $where ORDER BY m.full_name", array_merge([$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'], $params));
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'payments' => self::column('Payments', 'int'), 'days' => self::column('Days covered', 'int'), 'saved' => self::column('Saved', 'money'),
                'withdrawn' => self::column('Withdrawn', 'money'), 'charges' => self::column('Charges', 'money'), 'balance' => self::column('Balance today', 'money')],
            'rows' => $rows, 'totals' => self::totals($rows, ['saved', 'withdrawn', 'charges', 'balance'], ['payments', 'days']),
        ];
    }

    private static function accounts(array $f, string $extra, array $extraParams, string $order): array
    {
        [$where, $params] = self::memberWhere($f);
        return Database::all("SELECT m.id, m.member_no, m.full_name, m.phone, m.collector_id, c.full_name AS collector, a.* FROM members m JOIN member_accounts a ON a.member_id=m.id LEFT JOIN users c ON c.id=m.collector_id
            WHERE $where AND $extra ORDER BY $order", array_merge($params, $extraParams));
    }

    private static function reportAdvance(array $f): array
    {
        $today = Clock::today();
        $rows = self::accounts($f, "m.status='Active' AND a.covered_until>?", [$today], 'a.covered_until DESC');
        $advance = Database::all("SELECT member_id, COUNT(*) AS days, SUM(amount) AS value FROM daily_contribution_records WHERE status='paid' AND contribution_date>? GROUP BY member_id", [$today]);
        $byMember = array_column($advance, null, 'member_id');
        foreach ($rows as &$row) {
            $row['days'] = $byMember[$row['member_id']]['days'] ?? 0;
            $row['value'] = $byMember[$row['member_id']]['value'] ?? '0.00';
        }
        unset($row);
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'phone' => self::column('Phone'), 'collector' => self::column('Collector'), 'covered_until' => self::column('Paid up to', 'date'),
                'next_payment_date' => self::column('Next payment', 'date'), 'days' => self::column('Days ahead', 'int'), 'value' => self::column('Paid in advance', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['value'], ['days']) : [],
        ];
    }

    private static function overdueAccounts(array $f): array
    {
        $rows = self::accounts($f, "m.status='Active' AND a.next_payment_date<?", [Clock::today()], 'a.next_payment_date, m.full_name');
        $owed = MemberLedger::outstanding(array_map(static fn ($r) => (int) $r['member_id'], $rows));
        foreach ($rows as &$row) {
            $row['owed'] = $owed[$row['member_id']];
        }
        unset($row);
        return array_values(array_filter($rows, static fn ($r) => $r['owed']['days'] > 0));
    }

    private static function reportOverdue(array $f): array
    {
        $rows = [];
        foreach (self::overdueAccounts($f) as $account) {
            foreach ($account['owed']['dates'] as $date => $amount) {
                $rows[] = ['member_no' => $account['member_no'], 'full_name' => $account['full_name'], 'phone' => $account['phone'], 'collector' => $account['collector'], 'date' => $date, 'late' => Dates::diff($date, Clock::today()), 'amount' => Money::decimal($amount)];
            }
        }
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'phone' => self::column('Phone'), 'collector' => self::column('Collector'), 'date' => self::column('Unpaid day', 'date'), 'late' => self::column('Days late', 'int'), 'amount' => self::column('Amount', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['amount']) : [],
        ];
    }

    private static function reportOutstanding(array $f): array
    {
        $rows = [];
        foreach (self::overdueAccounts($f) as $a) {
            $rows[] = ['member_no' => $a['member_no'], 'full_name' => $a['full_name'], 'phone' => $a['phone'], 'collector' => $a['collector'], 'since' => $a['owed']['since'], 'days' => $a['owed']['days'],
                'owed' => Money::decimal($a['owed']['amount']), 'credit' => $a['unapplied_credit'], 'to_pay' => Money::decimal(max(0, $a['owed']['amount'] - Money::minor($a['unapplied_credit'])))];
        }
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'phone' => self::column('Phone'), 'collector' => self::column('Collector'), 'since' => self::column('Unpaid since', 'date'), 'days' => self::column('Days', 'int'),
                'owed' => self::column('Outstanding', 'money'), 'credit' => self::column('Credit held', 'money'), 'to_pay' => self::column('To pay', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['owed', 'credit', 'to_pay'], ['days']) : [],
        ];
    }

    private static function reportExpiring(array $f): array
    {
        $rows = self::accounts($f, "m.status='Active' AND a.covered_until BETWEEN ? AND ?", [$f['from'], $f['to']], 'a.covered_until, m.full_name');
        $today = Clock::today();
        foreach ($rows as &$row) {
            $left = Dates::diff($today, $row['covered_until']);
            $row['when'] = $left < 0 ? plural(-$left, 'day') . ' ago' : ($left === 0 ? 'Today' : 'In ' . plural($left, 'day'));
        }
        unset($row);
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'phone' => self::column('Phone'), 'collector' => self::column('Collector'), 'covered_until' => self::column('Expires', 'date'), 'when' => self::column('When'), 'next_payment_date' => self::column('Next payment', 'date')],
            'rows' => $rows,
        ];
    }

    private static function reportWithdrawals(array $f): array
    {
        [$where, $params] = self::memberWhere($f);
        $where .= ' AND w.requested_at BETWEEN ? AND ?';
        array_push($params, $f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59');
        if ($f['status'] !== '') {
            $where .= ' AND w.status=?';
            $params[] = $f['status'];
        }
        if ($f['method']) {
            $where .= ' AND w.payment_method_id=?';
            $params[] = $f['method'];
        }
        $rows = Database::all("SELECT w.request_no, m.member_no, m.full_name, w.requested_at, w.request_type, pm.name AS method, w.amount, IF(d.status='completed',d.charge_amount,NULL) AS fee, IF(d.status='completed',d.net_amount,NULL) AS paid,
                IF(d.status='reversed','reversed',w.status) AS state, d.completed_at, u.full_name AS reviewer
            FROM withdrawal_requests w JOIN members m ON m.id=w.member_id JOIN payment_methods pm ON pm.id=w.payment_method_id LEFT JOIN withdrawals d ON d.request_id=w.id LEFT JOIN users u ON u.id=w.reviewed_by WHERE $where ORDER BY w.requested_at", $params);
        foreach ($rows as &$row) {
            $row['state'] = ucfirst($row['state']);
            $row['request_type'] = ucfirst($row['request_type']);
        }
        unset($row);
        return [
            'columns' => ['request_no' => self::column('Request'), 'member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'requested_at' => self::column('Requested', 'date'), 'request_type' => self::column('Type'), 'method' => self::column('Method'),
                'state' => self::column('Status'), 'reviewer' => self::column('Reviewed by'), 'completed_at' => self::column('Paid on', 'date'), 'amount' => self::column('Requested', 'money'), 'fee' => self::column('Fee', 'money'), 'paid' => self::column('Paid out', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['amount', 'fee', 'paid']) : [],
        ];
    }

    private static function reportCollectors(array $f): array
    {
        $rows = Database::all("SELECT u.id, u.full_name, r.name AS role,
                (SELECT COUNT(*) FROM members m WHERE m.collector_id=u.id AND m.status='Active') AS assigned,
                (SELECT COUNT(*) FROM members m WHERE m.created_by=u.id AND m.registration_date BETWEEN ? AND ?) AS registered,
                COUNT(t.id) AS payments, COALESCE(SUM(t.days_covered),0) AS days, COALESCE(SUM(IF(pm.is_cash=1,t.amount,0)),0) AS cash, COALESCE(SUM(t.amount),0) AS total
            FROM users u JOIN roles r ON r.id=u.role_id AND r.slug<>'member' LEFT JOIN transactions t ON t.recorded_by=u.id AND t.type='contribution' AND t.status='approved' AND t.transaction_date BETWEEN ? AND ?
            LEFT JOIN payment_methods pm ON pm.id=t.payment_method_id" . ($f['collector'] ? ' WHERE u.id=?' : '') . ' GROUP BY u.id, u.full_name, r.name HAVING payments>0 OR assigned>0 OR registered>0 ORDER BY total DESC',
            array_merge([$f['from'], $f['to'], $f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'], $f['collector'] ? [$f['collector']] : []));
        $late = [];
        foreach (self::overdueAccounts(['member' => 0, 'collector' => $f['collector']]) as $account) {
            $id = (int) $account['collector_id'];
            $late[$id]['members'] = ($late[$id]['members'] ?? 0) + 1;
            $late[$id]['amount'] = ($late[$id]['amount'] ?? 0) + $account['owed']['amount'];
        }
        foreach ($rows as &$row) {
            $row['overdue'] = $late[$row['id']]['members'] ?? 0;
            $row['arrears'] = Money::decimal($late[$row['id']]['amount'] ?? 0);
        }
        unset($row);
        return [
            'columns' => ['full_name' => self::column('Collector'), 'role' => self::column('Role'), 'assigned' => self::column('Active members', 'int'), 'registered' => self::column('New members', 'int'), 'payments' => self::column('Payments', 'int'), 'days' => self::column('Days covered', 'int'),
                'cash' => self::column('Cash', 'money'), 'total' => self::column('Collected', 'money'), 'overdue' => self::column('Overdue members', 'int'), 'arrears' => self::column('Arrears', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['cash', 'total', 'arrears'], ['assigned', 'registered', 'payments', 'days', 'overdue']) : [],
        ];
    }

    private static function reportTransactions(array $f): array
    {
        [$where, $params] = Transaction::where(['from' => $f['from'], 'to' => $f['to'], 'member' => $f['member'], 'recorder' => $f['collector'], 'method' => $f['method'], 'status' => $f['status']]);
        $rows = Database::all("SELECT t.reference, t.transaction_date, t.type, t.member_no, t.member_name, pm.name AS method, t.daily_rate, t.days_covered, t.previous_expiry, t.new_expiry, t.next_payment_date, t.remaining_credit, u.full_name AS staff, t.status, t.amount
            FROM transactions t JOIN members m ON m.id=t.member_id JOIN users u ON u.id=t.recorded_by LEFT JOIN payment_methods pm ON pm.id=t.payment_method_id WHERE $where ORDER BY t.transaction_date, t.id", $params);
        foreach ($rows as &$row) {
            $row['type'] = ucfirst($row['type']);
            $row['status'] = ucfirst($row['status']);
        }
        unset($row);
        return [
            'columns' => ['reference' => self::column('Reference'), 'transaction_date' => self::column('Date', 'datetime'), 'type' => self::column('Type'), 'member_no' => self::column('Member ID'), 'member_name' => self::column('Name'), 'method' => self::column('Method'),
                'daily_rate' => self::column('Rate', 'money'), 'days_covered' => self::column('Days', 'int'), 'previous_expiry' => self::column('Old expiry', 'date'), 'new_expiry' => self::column('New expiry', 'date'), 'next_payment_date' => self::column('Next due', 'date'),
                'remaining_credit' => self::column('Credit', 'money'), 'staff' => self::column('Recorded by'), 'status' => self::column('Status'), 'amount' => self::column('Amount', 'money')],
            'rows' => $rows,
        ];
    }

    private static function reportBalances(array $f): array
    {
        $extra = $f['status'] !== '' ? 'm.status=?' : "m.status<>'Archived'";
        [$where, $params] = self::memberWhere($f);
        $rows = Database::all("SELECT m.member_no, m.full_name, m.status, a.total_deposits, a.total_withdrawals, a.total_charges, a.balance, a.unapplied_credit,
                COALESCE((SELECT SUM(w.amount) FROM withdrawal_requests w WHERE w.member_id=m.id AND w.status='approved'),0) AS reserved
            FROM members m JOIN member_accounts a ON a.member_id=m.id WHERE $where AND $extra ORDER BY m.full_name", array_merge($params, $f['status'] !== '' ? [$f['status']] : []));
        foreach ($rows as &$row) {
            $row['available'] = Money::decimal(Money::minor($row['balance']) - Money::minor($row['reserved']));
        }
        unset($row);
        return [
            'columns' => ['member_no' => self::column('Member ID'), 'full_name' => self::column('Name'), 'status' => self::column('Status'), 'total_deposits' => self::column('Deposits', 'money'), 'total_withdrawals' => self::column('Withdrawals', 'money'),
                'total_charges' => self::column('Charges', 'money'), 'balance' => self::column('Balance', 'money'), 'reserved' => self::column('Reserved', 'money'), 'available' => self::column('Available', 'money')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['total_deposits', 'total_withdrawals', 'total_charges', 'balance', 'reserved', 'available']) : [],
        ];
    }

    /** Cash one person took in and paid out on one day, per the ledger. */
    public static function expectedCash(int $userId, string $date): int
    {
        $sum = static fn (string $sql) => Money::minor(Database::value($sql, [$userId, "$date 00:00:00", "$date 23:59:59"]));
        $cash = 'JOIN payment_methods pm ON pm.id=t.payment_method_id AND pm.is_cash=1';
        $tail = "$cash WHERE t.recorded_by=? AND t.status IN ('approved','reversed') AND t.transaction_date BETWEEN ? AND ?";
        // A reversed payment still came in that day; its reversal takes it out on the day it is
        // posted, from the person who recorded the payment, whoever pressed Reverse.
        $undone = "JOIN transactions o ON o.id=t.reversal_of $cash WHERE o.recorded_by=? AND t.transaction_date BETWEEN ? AND ?";
        return $sum("SELECT SUM(t.amount) FROM transactions t $tail AND t.type='contribution'")
            - $sum("SELECT SUM(t.amount) FROM transactions t $tail AND t.type='withdrawal'")
            - $sum("SELECT SUM(t.amount) FROM transactions t $undone AND o.type='contribution'")
            + $sum("SELECT SUM(t.amount) FROM transactions t $undone AND o.type='withdrawal'");
    }

    private static function reportReconciliation(array $f): array
    {
        $params = [$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'];
        $only = $f['collector'] ? ' AND COALESCE(o.recorded_by,t.recorded_by)=' . (int) $f['collector'] : '';
        $rows = Database::all("SELECT COALESCE(o.recorded_by,t.recorded_by) AS user_id, DATE(t.transaction_date) AS day, u.full_name,
                SUM(IF(t.type='contribution',t.amount,0)) AS cash_in, SUM(IF(t.type='withdrawal',t.amount,0)) AS cash_out,
                SUM(CASE WHEN o.type='contribution' THEN -t.amount WHEN o.type='withdrawal' THEN t.amount ELSE 0 END) AS reversals
            FROM transactions t JOIN payment_methods pm ON pm.id=t.payment_method_id AND pm.is_cash=1 LEFT JOIN transactions o ON o.id=t.reversal_of JOIN users u ON u.id=COALESCE(o.recorded_by,t.recorded_by)
            WHERE t.status IN ('approved','reversed') AND t.transaction_date BETWEEN ? AND ?$only GROUP BY user_id, day, u.full_name ORDER BY day DESC, u.full_name", $params);
        $counts = [];
        foreach (Database::all('SELECT c.*, u.full_name FROM cash_reconciliations c JOIN users u ON u.id=c.user_id WHERE c.recon_date BETWEEN ? AND ?' . ($f['collector'] ? ' AND c.user_id=' . (int) $f['collector'] : ''), [$f['from'], $f['to']]) as $c) {
            $counts[$c['user_id'] . '|' . $c['recon_date']] = $c;
        }
        // Someone can be counted on a day without cash entries; show that too.
        $listed = array_map(static fn ($r) => $r['user_id'] . '|' . $r['day'], $rows);
        foreach (array_diff_key($counts, array_flip($listed)) as $c) {
            $rows[] = ['user_id' => $c['user_id'], 'day' => $c['recon_date'], 'full_name' => $c['full_name'], 'cash_in' => '0.00', 'cash_out' => '0.00', 'reversals' => '0.00'];
        }
        usort($rows, static fn ($a, $b) => [$b['day'], $a['full_name']] <=> [$a['day'], $b['full_name']]);
        foreach ($rows as &$row) {
            $expected = Money::minor($row['cash_in']) - Money::minor($row['cash_out']) + Money::minor($row['reversals']);
            $count = $counts[$row['user_id'] . '|' . $row['day']] ?? null;
            $row['expected'] = Money::decimal($expected);
            $row['counted'] = $count['counted_amount'] ?? null;
            $row['difference'] = $count ? Money::decimal(Money::minor($count['counted_amount']) - $expected) : null;
            $row['state'] = $count ? (Money::minor($count['counted_amount']) === $expected ? 'Balanced' : 'Difference') : 'Not counted';
            $row['notes'] = $count['notes'] ?? '';
        }
        unset($row);
        return [
            'columns' => ['day' => self::column('Date', 'date'), 'full_name' => self::column('Staff'), 'cash_in' => self::column('Cash in', 'money'), 'cash_out' => self::column('Cash out', 'money'), 'reversals' => self::column('Reversals', 'money'),
                'expected' => self::column('Expected', 'money'), 'counted' => self::column('Counted', 'money'), 'difference' => self::column('Difference', 'money'), 'state' => self::column('Result'), 'notes' => self::column('Notes')],
            'rows' => $rows, 'totals' => $rows ? self::totals($rows, ['cash_in', 'cash_out', 'reversals', 'expected', 'counted', 'difference']) : [],
        ];
    }

    private static function reportAudit(array $f): array
    {
        $rows = Database::all("SELECT a.created_at, COALESCE(u.full_name,'System') AS person, a.action, a.description, a.ip_address FROM audit_logs a LEFT JOIN users u ON u.id=a.user_id
            WHERE a.created_at BETWEEN ? AND ?" . ($f['collector'] ? ' AND a.user_id=?' : '') . ' ORDER BY a.created_at DESC, a.id DESC LIMIT 5000', array_merge([$f['from'] . ' 00:00:00', $f['to'] . ' 23:59:59'], $f['collector'] ? [$f['collector']] : []));
        return [
            'columns' => ['created_at' => self::column('Time', 'datetime'), 'person' => self::column('Person'), 'action' => self::column('Action'), 'description' => self::column('What happened'), 'ip_address' => self::column('Address')],
            'rows' => $rows,
        ];
    }
}
