<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\HttpException;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\CampaignService;
use Ayu\Services\PaymentService;

final class PaymentController extends Controller
{
    private const BASE_SQL = "FROM payments p
        JOIN obligations o ON o.id = p.obligation_id
        JOIN campaigns c ON c.id = o.campaign_id
        LEFT JOIN members m ON m.id = o.member_id
        LEFT JOIN households h ON h.id = o.household_id
        JOIN users ru ON ru.id = p.recorded_by
        LEFT JOIN users vu ON vu.id = p.reviewed_by";

    private function filters(Request $req): array
    {
        $where = ['1 = 1'];
        $params = [];
        $status = $req->query('status');
        if (in_array($status, ['pending', 'confirmed', 'rejected', 'reversed'], true)) {
            $where[] = 'p.status = ?';
            $params[] = $status;
        }
        if (isset(PaymentService::METHODS[$req->query('method')])) {
            $where[] = 'p.method = ?';
            $params[] = $req->query('method');
        }
        if (($q = $req->query('q')) !== '') {
            $where[] = '(p.reference_no LIKE ? OR p.receipt_no LIKE ? OR m.full_name LIKE ? OR h.name LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%", "%$q%");
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('from'))) {
            $where[] = 'p.paid_on >= ?';
            $params[] = $req->query('from');
        }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('to'))) {
            $where[] = 'p.paid_on <= ?';
            $params[] = $req->query('to');
        }
        if ($req->int('campaign_id', true)) {
            $where[] = 'c.id = ?';
            $params[] = $req->int('campaign_id', true);
        }
        return [implode(' AND ', $where), $params];
    }

    public function index(Request $req): string
    {
        [$where, $params] = $this->filters($req);
        $pager = $this->paginate('SELECT COUNT(*) ' . self::BASE_SQL . " WHERE $where", $params, $req, 30);
        $payments = $this->db->all(
            'SELECT p.*, c.title AS campaign, COALESCE(m.full_name, h.name) AS payer, o.member_id, o.household_id,
                    ru.full_name AS recorder, vu.full_name AS reviewer ' . self::BASE_SQL . " WHERE $where ORDER BY p.id DESC" . $pager->sql(),
            $params
        );
        $total = $this->db->value('SELECT COALESCE(SUM(p.amount),0) ' . self::BASE_SQL . " WHERE $where", $params);
        return $this->view('payments/index', ['title' => 'Payments'] + compact('payments', 'pager', 'total'));
    }

    public function export(Request $req): never
    {
        [$where, $params] = $this->filters($req);
        $rows = $this->db->all(
            'SELECT p.paid_on, p.reference_no, p.receipt_no, COALESCE(m.full_name, h.name), c.title, p.method, p.amount, p.status, ru.full_name, vu.full_name '
            . self::BASE_SQL . " WHERE $where ORDER BY p.paid_on, p.id",
            $params
        );
        $this->audit('payments.exported', null, null, ['rows' => count($rows)]);
        $this->csv('payments-' . date('Ymd') . '.csv', ['Date paid', 'Reference', 'Receipt', 'Payer', 'Campaign', 'Method', 'Amount', 'Status', 'Recorded by', 'Reviewed by'], $rows);
    }

    public function create(Request $req): string
    {
        $where = "c.status = 'active' AND o.status = 'open'";
        $params = [];
        if ($cid = $req->int('campaign_id', true)) {
            $where .= ' AND c.id = ?';
            $params[] = $cid;
        }
        $options = $this->db->all(
            "SELECT o.id, COALESCE(m.full_name, CONCAT(h.name, ' (household)')) AS payer, m.membership_no, c.title, o.amount_due,
                COALESCE(SUM(CASE WHEN p.status IN ('pending','confirmed') THEN p.amount END), 0) AS taken
             FROM obligations o JOIN campaigns c ON c.id = o.campaign_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE $where
             GROUP BY o.id, payer, m.membership_no, c.title, o.amount_due, c.created_at
             HAVING taken < o.amount_due
             ORDER BY payer, c.created_at DESC
             LIMIT 2000",
            $params
        );
        $selected = $req->int('obligation_id', true);
        return $this->view('payments/create', ['title' => 'Record payment'] + compact('options', 'selected'));
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))
            ->id('obligation_id', 'obligation')
            ->money('amount', 'Amount')
            ->in('method', 'payment method', array_keys(PaymentService::METHODS))
            ->pattern('reference_no', 'Reference', '/^[A-Za-z0-9._\/ -]{3,100}$/', 'must be 3-100 letters, numbers, dashes or slashes.')
            ->date('paid_on', 'Date paid')
            ->optional('notes', 'Notes')
            ->validate();
        $id = $this->app->service(PaymentService::class)->record($d, $this->userId());
        $next = $req->input('next') === 'another' ? 'payments/create' : 'payments';
        $this->redirect($next, $next === 'payments' ? ['status' => 'pending'] : [], "Payment {$d['reference_no']} recorded. It needs confirmation by another officer before a receipt is issued.");
    }

    public function confirm(Request $req): never
    {
        $receipt = $this->app->service(PaymentService::class)->confirm($req->int('id'), $this->userId());
        $this->redirect('payments', ['status' => 'pending'], "Payment confirmed. Receipt $receipt issued.");
    }

    public function reject(Request $req): never
    {
        $this->app->service(PaymentService::class)->reject($req->int('id'), $req->input('note'), $this->userId());
        $this->redirect('payments', ['status' => 'pending'], 'Payment rejected.', 'info');
    }

    public function receipt(Request $req): string
    {
        $id = $req->int('id', true);
        $payment = $this->db->one(
            'SELECT p.*, c.title AS campaign, c.category, COALESCE(m.full_name, h.name) AS payer, m.membership_no, h.name AS household,
                    ru.full_name AS recorder, vu.full_name AS reviewer ' . self::BASE_SQL . ' WHERE p.id = ?',
            [$id]
        );
        if (!$payment || !in_array($payment['status'], ['confirmed', 'reversed'], true)) {
            throw new HttpException(404, 'Receipts exist only for confirmed payments.');
        }
        $this->audit('receipt.viewed', 'payment', $id);
        return $this->app->view->render('print/receipt', ['title' => 'Official receipt', 'payment' => $payment, 'back' => url('payments')], 'layouts/print');
    }
}
