<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\ExpenseService;
use Ayu\Services\PaymentService;

final class ExpenseController extends Controller
{
    public function index(Request $req): string
    {
        $status = $req->query('status');
        $where = in_array($status, ['pending', 'approved', 'rejected', 'paid', 'cancelled'], true) ? 'WHERE e.status = ?' : '';
        $pager = $this->paginate("SELECT COUNT(*) FROM expenses e $where", $where ? [$status] : [], $req, 30);
        $expenses = $this->db->all(
            "SELECT e.*, f.name AS fund, u.full_name AS requester,
                (SELECT COUNT(*) FROM expense_approvals a WHERE a.expense_id = e.id AND a.decision = 'approved') AS approvals,
                (SELECT COUNT(*) FROM expense_approvals a WHERE a.expense_id = e.id AND a.approver_id = ?) AS my_decision
             FROM expenses e JOIN funds f ON f.id = e.fund_id JOIN users u ON u.id = e.requested_by
             $where ORDER BY e.id DESC" . $pager->sql(),
            array_merge([$this->userId()], $where ? [$status] : [])
        );
        $funds = $this->db->pairs('SELECT id, name FROM funds WHERE active = 1 ORDER BY id');
        $welfare = $this->db->pairs("SELECT id, CONCAT(title, ' (', DATE_FORMAT(event_date, '%d %b %Y'), ')') FROM welfare_events ORDER BY event_date DESC LIMIT 50");
        $required = $this->app->service(ExpenseService::class)->requiredApprovals();
        return $this->view('expenses/index', ['title' => 'Expenses'] + compact('expenses', 'funds', 'welfare', 'required', 'status', 'pager'));
    }

    public function show(Request $req): string
    {
        $id = $req->int('id', true);
        $expense = $this->findOr404(
            'SELECT e.*, f.name AS fund, u.full_name AS requester, pu.full_name AS payer_officer, w.title AS welfare_title
             FROM expenses e JOIN funds f ON f.id = e.fund_id JOIN users u ON u.id = e.requested_by
             LEFT JOIN users pu ON pu.id = e.paid_by LEFT JOIN welfare_events w ON w.id = e.welfare_event_id WHERE e.id = ?',
            [$id]
        );
        $decisions = $this->db->all('SELECT a.*, u.full_name FROM expense_approvals a JOIN users u ON u.id = a.approver_id WHERE a.expense_id = ? ORDER BY a.id', [$id]);
        $required = $this->app->service(ExpenseService::class)->requiredApprovals();
        $iDecided = (bool) array_filter($decisions, fn ($d) => (int) $d['approver_id'] === $this->userId());
        $iApproved = (bool) array_filter($decisions, fn ($d) => (int) $d['approver_id'] === $this->userId() && $d['decision'] === 'approved');
        return $this->view('expenses/show', ['title' => 'Expense #' . $id, 'methods' => PaymentService::METHODS] + compact('expense', 'decisions', 'required', 'iDecided', 'iApproved'));
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))
            ->id('fund_id', 'fund')
            ->required('payee', 'Payee', 150)
            ->text('description', 'Purpose', true, 5000)
            ->money('amount', 'Amount')
            ->id('welfare_event_id', 'welfare event', false)
            ->validate();
        $id = $this->app->service(ExpenseService::class)->request($d, $this->userId());
        $this->redirect('expenses/show', ['id' => $id], 'Expense request submitted for approval.');
    }

    public function decide(Request $req): never
    {
        $id = $req->int('id');
        $status = $this->app->service(ExpenseService::class)->decide($id, $req->input('decision'), $req->input('note') ?: null, $this->userId());
        $msg = match ($status) {
            'approved' => 'Expense approved. The treasurer can now disburse it.',
            'rejected' => 'Expense rejected.',
            default => 'Approval recorded. Further approvals are required.',
        };
        $this->redirect('expenses/show', ['id' => $id], $msg);
    }

    public function pay(Request $req): never
    {
        $id = $req->int('id');
        $d = (new Validator($req))
            ->in('method', 'payment method', array_keys(PaymentService::METHODS))
            ->pattern('reference', 'Voucher / reference', '/^[A-Za-z0-9._\/ -]{3,100}$/', 'must be 3-100 letters, numbers, dashes or slashes.')
            ->date('paid_on', 'Payment date')
            ->validate();
        $this->app->service(ExpenseService::class)->pay($id, $d, $this->userId());
        $this->redirect('expenses/show', ['id' => $id], 'Expense paid and posted to the ledger.');
    }

    public function cancel(Request $req): never
    {
        $id = $req->int('id');
        $this->app->service(ExpenseService::class)->cancel($id, $this->userId());
        $this->redirect('expenses/show', ['id' => $id], 'Request cancelled.', 'info');
    }

    public function voucher(Request $req): string
    {
        $id = $req->int('id', true);
        $expense = $this->findOr404(
            'SELECT e.*, f.name AS fund, u.full_name AS requester, pu.full_name AS payer_officer
             FROM expenses e JOIN funds f ON f.id = e.fund_id JOIN users u ON u.id = e.requested_by
             LEFT JOIN users pu ON pu.id = e.paid_by WHERE e.id = ? AND e.status = ?',
            [$id, 'paid']
        );
        $decisions = $this->db->all("SELECT a.*, u.full_name FROM expense_approvals a JOIN users u ON u.id = a.approver_id WHERE a.expense_id = ? AND a.decision = 'approved'", [$id]);
        return $this->app->view->render('print/voucher', ['title' => 'Payment voucher', 'back' => url('expenses/show', ['id' => $id])] + compact('expense', 'decisions'), 'layouts/print');
    }
}
