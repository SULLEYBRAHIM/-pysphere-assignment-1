<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Money;
use Ayu\Core\Request;
use Ayu\Services\LedgerService;

final class DashboardController extends Controller
{
    public function index(Request $req): string
    {
        $uid = $this->userId();
        $stats = [
            'members'    => (int) $this->db->value("SELECT COUNT(*) FROM members WHERE status = 'active'"),
            'households' => (int) $this->db->value('SELECT COUNT(*) FROM households WHERE active = 1'),
            'month'      => $this->db->value("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='confirmed' AND paid_on >= ?", [date('Y-m-01')]),
            'arrears'    => $this->db->value(
                "SELECT COALESCE(SUM(GREATEST(o.amount_due - COALESCE(p.paid,0), 0)),0)
                 FROM obligations o JOIN campaigns c ON c.id = o.campaign_id
                 LEFT JOIN (SELECT obligation_id, SUM(amount) paid FROM payments WHERE status='confirmed' GROUP BY obligation_id) p ON p.obligation_id = o.id
                 WHERE o.status = 'open' AND c.status = 'active'"
            ),
        ];

        $tasks = [];
        if ($this->auth->can('payments.review')) {
            $tasks[] = ['Payments waiting for your confirmation', (int) $this->db->value("SELECT COUNT(*) FROM payments WHERE status='pending' AND recorded_by <> ?", [$uid]), url('payments', ['status' => 'pending'])];
        }
        if ($this->auth->can('expenses.approve')) {
            $tasks[] = ['Expense requests to decide', (int) $this->db->value(
                "SELECT COUNT(*) FROM expenses e WHERE e.status='pending' AND e.requested_by <> ?
                 AND NOT EXISTS (SELECT 1 FROM expense_approvals a WHERE a.expense_id = e.id AND a.approver_id = ?)", [$uid, $uid]), url('expenses', ['status' => 'pending'])];
        }
        if ($this->auth->can('expenses.pay')) {
            $tasks[] = ['Approved expenses to disburse', (int) $this->db->value("SELECT COUNT(*) FROM expenses WHERE status='approved'"), url('expenses', ['status' => 'approved'])];
        }
        if ($this->auth->can('reversals.review')) {
            $tasks[] = ['Reversal requests to review', (int) $this->db->value("SELECT COUNT(*) FROM payment_reversals WHERE status='pending' AND requested_by <> ?", [$uid]), url('reversals')];
        }
        if ($this->auth->can('banking.manage')) {
            $tasks[] = ['Unmatched bank lines', (int) $this->db->value('SELECT COUNT(*) FROM bank_transactions t LEFT JOIN bank_matches m ON m.bank_transaction_id = t.id WHERE m.id IS NULL'), url('banking')];
        }
        if ($this->auth->can('settings.manage') && !$this->db->value('SELECT id FROM savings_rates LIMIT 1')) {
            $tasks[] = ['Monthly savings rate not yet set', 1, url('settings')];
        }

        $balances = null;
        if ($this->auth->can('ledger.view')) {
            $ledger = $this->app->service(LedgerService::class);
            $balances = ['Cash on hand' => $ledger->balance('1000'), 'Mobile money' => $ledger->balance('1100'), 'Bank' => $ledger->balance('1200'), 'Member savings held' => -$ledger->balance('2100')];
        }

        $trend = [];
        if ($this->auth->can('payments.view')) {
            $rows = $this->db->pairs(
                "SELECT DATE_FORMAT(paid_on, '%Y-%m') m, SUM(amount) FROM payments
                 WHERE status = 'confirmed' AND paid_on >= ? GROUP BY m",
                [date('Y-m-01', strtotime('first day of -5 months'))]
            );
            for ($i = 5; $i >= 0; $i--) {
                $m = date('Y-m', strtotime("first day of -$i months"));
                $trend[$m] = Money::toPesewas($rows[$m] ?? 0);
            }
        }

        $campaigns = $this->db->all(
            "SELECT c.id, c.title, c.category, SUM(o.amount_due) due,
                COALESCE(SUM(p.paid), 0) paid
             FROM campaigns c JOIN obligations o ON o.campaign_id = c.id AND o.status = 'open'
             LEFT JOIN (SELECT obligation_id, SUM(amount) paid FROM payments WHERE status='confirmed' GROUP BY obligation_id) p ON p.obligation_id = o.id
             WHERE c.status = 'active' GROUP BY c.id, c.title, c.category ORDER BY c.created_at DESC LIMIT 6"
        );
        $meetings = $this->db->all("SELECT id, title, meeting_at, venue FROM meetings WHERE meeting_at >= NOW() AND status = 'scheduled' ORDER BY meeting_at LIMIT 4");
        $news = $this->db->all('SELECT id, title, body, created_at FROM announcements WHERE (expires_on IS NULL OR expires_on >= CURDATE()) ORDER BY pinned DESC, created_at DESC LIMIT 3');

        return $this->view('dashboard/index', ['title' => 'Dashboard'] + compact('stats', 'tasks', 'balances', 'trend', 'campaigns', 'meetings', 'news'));
    }
}
