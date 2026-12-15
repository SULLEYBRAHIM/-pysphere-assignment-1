<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\HttpException;
use Ayu\Core\Money;
use Ayu\Core\Request;
use Ayu\Services\LedgerService;
use Ayu\Services\MemberService;

/** Printable (save as PDF from the browser) and CSV reports. */
final class ReportController extends Controller
{
    public const REPORTS = [
        'summary'    => ['Contribution summary', 'Assessed, collected and outstanding by campaign, for a period.'],
        'payments'   => ['Payments register', 'Every payment in a date range with method, status and officers.'],
        'arrears'    => ['Arrears list', 'Members and households with outstanding balances on active campaigns.'],
        'funds'      => ['Income and expenditure by fund', 'Money received and spent per fund, from the ledger.'],
        'trial'      => ['Trial balance', 'Debit and credit balances of every ledger account.'],
        'expenses'   => ['Expenditure register', 'Paid expenses in a date range.'],
        'attendance' => ['Meeting attendance', 'Attendance rate per member across meetings in a period.'],
    ];

    public function index(Request $req): string
    {
        $members = $this->db->pairs("SELECT id, CONCAT(full_name, ' (', membership_no, ')') FROM members ORDER BY full_name");
        return $this->view('reports/index', ['title' => 'Reports', 'reports' => self::REPORTS, 'members' => $members]);
    }

    public function show(Request $req): string
    {
        $type = $req->query('type');
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('from')) ? $req->query('from') : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('to')) ? $req->query('to') : null;
        $period = $from || $to ? trim(($from ? 'From ' . date('d M Y', strtotime($from)) : '') . ($to ? ' to ' . date('d M Y', strtotime($to)) : '')) : 'All dates';

        if ($type === 'statement') {
            return $this->statement($req->int('member_id', true));
        }
        if ($type === 'campaign') {
            return $this->campaign($req->int('id', true), $req->query('format') === 'csv');
        }
        if (($type === 'trial' || $type === 'funds') && !$this->auth->can('ledger.view')) {
            throw new HttpException(403);
        }

        $report = match ($type) {
            'summary' => $this->summary($from, $to),
            'payments' => $this->payments($from, $to),
            'arrears' => $this->arrears(),
            'funds' => $this->funds($from, $to),
            'trial' => $this->trial($from, $to),
            'expenses' => $this->expenses($from, $to),
            'attendance' => $this->attendance($from, $to),
            default => throw new HttpException(404),
        };
        $report['period'] = $type === 'arrears' ? 'As at ' . date('d M Y') : $period;
        $this->audit('report.' . ($req->query('format') === 'csv' ? 'exported' : 'viewed'), null, null, ['type' => $type, 'from' => $from, 'to' => $to]);

        if ($req->query('format') === 'csv') {
            $this->csv($type . '-' . date('Ymd') . '.csv', $report['columns'], array_map(fn ($r) => array_map(fn ($v) => is_array($v) ? $v[0] : $v, $r), $report['rows']));
        }
        return $this->app->view->render('print/report', ['title' => self::REPORTS[$type][0], 'report' => $report, 'back' => url('reports')], 'layouts/print');
    }

    private function dateCond(string $col, ?string $from, ?string $to, array &$params): string
    {
        $sql = '';
        if ($from) { $sql .= " AND $col >= ?"; $params[] = $from; }
        if ($to) { $sql .= " AND $col <= ?"; $params[] = $to; }
        return $sql;
    }

    /** Wrap a decimal so the template right-aligns and formats it. */
    private static function m(mixed $v): array
    {
        return [Money::toDecimal(Money::toPesewas($v)), 'money'];
    }

    private function summary(?string $from, ?string $to): array
    {
        $params = [];
        $cond = $this->dateCond('p.paid_on', $from, $to, $params);
        $rows = $this->db->all(
            "SELECT c.title, c.category, c.status,
                (SELECT COALESCE(SUM(amount_due),0) FROM obligations WHERE campaign_id = c.id AND status = 'open') AS due,
                (SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN obligations o ON o.id = p.obligation_id WHERE o.campaign_id = c.id AND p.status = 'confirmed' $cond) AS paid,
                (SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN obligations o ON o.id = p.obligation_id WHERE o.campaign_id = c.id AND p.status = 'confirmed') AS paid_all
             FROM campaigns c ORDER BY c.created_at DESC",
            array_merge($params)
        );
        $out = [];
        $t = [0, 0, 0];
        foreach ($rows as $r) {
            $due = Money::toPesewas($r['due']);
            $paid = Money::toPesewas($r['paid']);
            $outstanding = max(0, $due - Money::toPesewas($r['paid_all']));
            $t[0] += $due; $t[1] += $paid; $t[2] += $outstanding;
            $out[] = [$r['title'], ucfirst($r['category']), ucfirst($r['status']), self::m($r['due']), self::m($r['paid']), self::m(Money::toDecimal($outstanding))];
        }
        return ['columns' => ['Campaign', 'Type', 'Status', 'Assessed', 'Collected in period', 'Outstanding now'], 'rows' => $out,
            'footer' => ['Total', '', '', self::m(Money::toDecimal($t[0])), self::m(Money::toDecimal($t[1])), self::m(Money::toDecimal($t[2]))]];
    }

    private function payments(?string $from, ?string $to): array
    {
        $params = [];
        $cond = $this->dateCond('p.paid_on', $from, $to, $params);
        $rows = $this->db->all(
            "SELECT p.paid_on, p.receipt_no, p.reference_no, COALESCE(m.full_name, h.name) payer, c.title, p.method, p.status, p.amount
             FROM payments p JOIN obligations o ON o.id = p.obligation_id JOIN campaigns c ON c.id = o.campaign_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             WHERE 1 = 1 $cond ORDER BY p.paid_on, p.id",
            $params
        );
        $total = 0;
        $out = [];
        foreach ($rows as $r) {
            if ($r['status'] === 'confirmed') { $total += Money::toPesewas($r['amount']); }
            $out[] = [date('d M Y', strtotime($r['paid_on'])), $r['receipt_no'] ?? '—', $r['reference_no'], $r['payer'], $r['title'], strtoupper($r['method']), ucfirst($r['status']), self::m($r['amount'])];
        }
        return ['columns' => ['Date', 'Receipt', 'Reference', 'Payer', 'Campaign', 'Method', 'Status', 'Amount'], 'rows' => $out,
            'footer' => ['Total confirmed', '', '', '', '', '', '', self::m(Money::toDecimal($total))]];
    }

    private function arrears(): array
    {
        $rows = $this->db->all(
            "SELECT COALESCE(m.full_name, CONCAT(h.name, ' (household)')) payer, m.membership_no, m.phone, c.title, c.due_date, o.amount_due,
                COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) paid
             FROM obligations o JOIN campaigns c ON c.id = o.campaign_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE o.status = 'open' AND c.status = 'active'
             GROUP BY o.id, payer, m.membership_no, m.phone, c.title, c.due_date, o.amount_due
             HAVING paid < o.amount_due ORDER BY payer, c.due_date"
        );
        $total = 0;
        $out = [];
        foreach ($rows as $r) {
            $bal = Money::toPesewas($r['amount_due']) - Money::toPesewas($r['paid']);
            $total += $bal;
            $out[] = [$r['payer'], $r['membership_no'] ?? '', $r['phone'] ?? '', $r['title'], $r['due_date'] ? date('d M Y', strtotime($r['due_date'])) : '—', self::m($r['amount_due']), self::m($r['paid']), self::m(Money::toDecimal($bal))];
        }
        return ['columns' => ['Payer', 'No.', 'Phone', 'Campaign', 'Due date', 'Due', 'Paid', 'Balance'], 'rows' => $out,
            'footer' => ['Total outstanding', '', '', '', '', '', '', self::m(Money::toDecimal($total))]];
    }

    private function funds(?string $from, ?string $to): array
    {
        $rows = $this->app->service(LedgerService::class)->fundSummary($from, $to);
        $out = [];
        $t = [0, 0, 0];
        foreach ($rows as $r) {
            $t[0] += Money::toPesewas($r['received']); $t[1] += Money::toPesewas($r['spent']); $t[2] += $r['net'];
            $out[] = [$r['name'], self::m($r['received']), self::m($r['spent']), self::m(Money::toDecimal($r['net']))];
        }
        return ['columns' => ['Fund', 'Received', 'Spent', 'Surplus / (deficit)'], 'rows' => $out,
            'footer' => ['Total', self::m(Money::toDecimal($t[0])), self::m(Money::toDecimal($t[1])), self::m(Money::toDecimal($t[2]))],
            'note' => 'Monthly savings are held on behalf of members (a liability), so they appear as received but are not union income.'];
    }

    private function trial(?string $from, ?string $to): array
    {
        $out = [];
        $td = $tc = 0;
        foreach ($this->app->service(LedgerService::class)->trialBalance($from, $to) as $t) {
            if (!$t['balance']) continue;
            $d = max(0, $t['balance']); $c = max(0, -$t['balance']); $td += $d; $tc += $c;
            $out[] = [$t['code'], $t['name'], ucfirst($t['type']), $d ? self::m(Money::toDecimal($d)) : '', $c ? self::m(Money::toDecimal($c)) : ''];
        }
        return ['columns' => ['Code', 'Account', 'Type', 'Debit', 'Credit'], 'rows' => $out,
            'footer' => ['', 'Totals', '', self::m(Money::toDecimal($td)), self::m(Money::toDecimal($tc))]];
    }

    private function expenses(?string $from, ?string $to): array
    {
        $params = [];
        $cond = $this->dateCond('e.paid_on', $from, $to, $params);
        $rows = $this->db->all(
            "SELECT e.paid_on, e.paid_reference, f.name, e.payee, e.description, e.paid_method, e.amount
             FROM expenses e JOIN funds f ON f.id = e.fund_id WHERE e.status = 'paid' $cond ORDER BY e.paid_on, e.id",
            $params
        );
        $total = 0;
        $out = [];
        foreach ($rows as $r) {
            $total += Money::toPesewas($r['amount']);
            $out[] = [date('d M Y', strtotime($r['paid_on'])), $r['paid_reference'], $r['name'], $r['payee'], $r['description'], strtoupper($r['paid_method']), self::m($r['amount'])];
        }
        return ['columns' => ['Date', 'Voucher', 'Fund', 'Payee', 'Purpose', 'Method', 'Amount'], 'rows' => $out,
            'footer' => ['Total', '', '', '', '', '', self::m(Money::toDecimal($total))]];
    }

    private function attendance(?string $from, ?string $to): array
    {
        $params = [];
        $cond = $this->dateCond('DATE(mt.meeting_at)', $from, $to, $params);
        $rows = $this->db->all(
            "SELECT m.full_name, m.membership_no, SUM(a.status = 'present') present, SUM(a.status = 'excused') excused, SUM(a.status = 'absent') absent, COUNT(a.meeting_id) total
             FROM members m LEFT JOIN attendance a ON a.member_id = m.id
             LEFT JOIN meetings mt ON mt.id = a.meeting_id
             WHERE m.status = 'active' AND (a.meeting_id IS NULL OR 1 = 1 $cond)
             GROUP BY m.id, m.full_name, m.membership_no ORDER BY m.full_name",
            $params
        );
        $out = array_map(fn ($r) => [$r['full_name'], $r['membership_no'], (int) $r['present'], (int) $r['excused'], (int) $r['absent'],
            $r['total'] ? round($r['present'] * 100 / $r['total']) . '%' : '—'], $rows);
        return ['columns' => ['Member', 'No.', 'Present', 'Excused', 'Absent', 'Rate'], 'rows' => $out];
    }

    private function statement(int $memberId): string
    {
        $member = $this->findOr404('SELECT * FROM members WHERE id = ?', [$memberId]);
        $statement = $this->app->service(MemberService::class)->statement($memberId);
        $this->audit('report.viewed', 'member', $memberId, ['type' => 'statement']);
        return $this->app->view->render('print/statement', ['title' => 'Member statement', 'member' => $member, 'statement' => $statement, 'back' => url('members/show', ['id' => $memberId])], 'layouts/print');
    }

    private function campaign(int $id, bool $csv): string
    {
        $campaign = $this->findOr404('SELECT c.*, f.name fund FROM campaigns c JOIN funds f ON f.id = c.fund_id WHERE c.id = ?', [$id]);
        $rows = $this->db->all(
            "SELECT COALESCE(m.full_name, h.name) payer, m.membership_no, o.amount_due, o.status,
                COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) paid
             FROM obligations o LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN payments p ON p.obligation_id = o.id WHERE o.campaign_id = ?
             GROUP BY o.id, payer, m.membership_no, o.amount_due, o.status ORDER BY payer",
            [$id]
        );
        $out = [];
        $t = [0, 0];
        foreach ($rows as $r) {
            $bal = $r['status'] === 'waived' ? 0 : max(0, Money::toPesewas($r['amount_due']) - Money::toPesewas($r['paid']));
            if ($r['status'] === 'open') { $t[0] += Money::toPesewas($r['paid']); $t[1] += $bal; }
            $out[] = [$r['payer'], $r['membership_no'] ?? '', self::m($r['amount_due']), self::m($r['paid']), self::m(Money::toDecimal($bal)), $r['status'] === 'waived' ? 'Waived' : ($bal ? 'Owing' : 'Settled')];
        }
        $report = ['columns' => ['Payer', 'No.', 'Due', 'Paid', 'Balance', 'Status'], 'rows' => $out,
            'footer' => ['Totals', '', '', self::m(Money::toDecimal($t[0])), self::m(Money::toDecimal($t[1])), ''],
            'period' => $campaign['fund'] . ' · ' . money($campaign['amount']) . ' per ' . $campaign['basis']];
        if ($csv) {
            $this->csv('campaign-' . $id . '.csv', $report['columns'], array_map(fn ($r) => array_map(fn ($v) => is_array($v) ? $v[0] : $v, $r), $out));
        }
        return $this->app->view->render('print/report', ['title' => $campaign['title'], 'report' => $report, 'back' => url('campaigns/show', ['id' => $id]), 'csvUrl' => url('reports/view', ['type' => 'campaign', 'id' => $id, 'format' => 'csv'])], 'layouts/print');
    }
}
