<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Services\ReversalService;

final class ReversalController extends Controller
{
    public function index(Request $req): string
    {
        $requests = $this->db->all(
            "SELECT r.*, p.reference_no, p.receipt_no, p.amount, p.id AS payment_id, COALESCE(m.full_name, h.name) AS payer,
                    rq.full_name AS requester, rv.full_name AS reviewer
             FROM payment_reversals r
             JOIN payments p ON p.id = r.payment_id
             JOIN obligations o ON o.id = p.obligation_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             JOIN users rq ON rq.id = r.requested_by LEFT JOIN users rv ON rv.id = r.reviewed_by
             ORDER BY r.status = 'pending' DESC, r.id DESC LIMIT 300"
        );
        $eligible = $this->auth->can('reversals.request') ? $this->db->pairs(
            "SELECT p.id, CONCAT(p.receipt_no, ' · ', p.reference_no, ' · ', COALESCE(m.full_name, h.name), ' · GH₵ ', p.amount)
             FROM payments p JOIN obligations o ON o.id = p.obligation_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN payment_reversals r ON r.payment_id = p.id AND r.status = 'pending'
             LEFT JOIN bank_matches bm ON bm.payment_id = p.id
             WHERE p.status = 'confirmed' AND r.id IS NULL AND bm.id IS NULL
             ORDER BY p.id DESC LIMIT 500"
        ) : [];
        return $this->view('reversals/index', ['title' => 'Payment reversals'] + compact('requests', 'eligible'));
    }

    public function store(Request $req): never
    {
        $this->app->service(ReversalService::class)->request($req->int('payment_id'), $req->input('reason'), $this->userId());
        $this->redirect('reversals', [], 'Reversal requested. Another officer must review it.');
    }

    public function review(Request $req): never
    {
        $decision = $req->input('decision');
        $this->app->service(ReversalService::class)->review($req->int('id'), $decision, $req->input('note') ?: null, $this->userId());
        $this->redirect('reversals', [], $decision === 'approved' ? 'Reversal approved and posted to the ledger.' : 'Reversal request rejected.');
    }
}
