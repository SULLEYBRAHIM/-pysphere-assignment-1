<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Member;
use App\Services\WithdrawalService;

final class WithdrawalController
{
    public const STATUSES = ['pending' => 'Pending', 'approved' => 'Approved', 'completed' => 'Completed', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled'];

    private const SELECT = "SELECT w.*, m.full_name, m.member_no, m.photo, m.collector_id, a.balance, pm.name AS method_name, pm.needs_reference, q.full_name AS requested_by_name, u.full_name AS reviewer,
            d.net_amount, d.charge_amount, d.completed_at, d.status AS payout_status, d.transaction_id, r.id AS receipt_id
        FROM withdrawal_requests w JOIN members m ON m.id=w.member_id JOIN member_accounts a ON a.member_id=m.id JOIN payment_methods pm ON pm.id=w.payment_method_id JOIN users q ON q.id=w.requested_by
        LEFT JOIN users u ON u.id=w.reviewed_by LEFT JOIN withdrawals d ON d.request_id=w.id LEFT JOIN receipts r ON r.transaction_id=d.transaction_id";

    public function index(): void
    {
        [$where, $params] = Member::scope();
        $filters = ['q' => Request::str('q'), 'status' => Request::str('status')];
        if ($filters['q'] !== '') {
            $like = '%' . addcslashes($filters['q'], '%_\\') . '%';
            $where .= ' AND (w.request_no LIKE ? OR m.full_name LIKE ? OR m.member_no LIKE ?)';
            array_push($params, $like, $like, $like);
        }
        if ($filters['status'] !== '') {
            $where .= ' AND w.status=?';
            $params[] = $filters['status'];
        }
        $total = (int) Database::value("SELECT COUNT(*) FROM withdrawal_requests w JOIN members m ON m.id=w.member_id WHERE $where", $params);
        $pages = max(1, (int) ceil($total / 20));
        $page = min(max(1, Request::int('page', 1)), $pages);
        $rows = Database::all(self::SELECT . " WHERE $where ORDER BY FIELD(w.status,'pending','approved') DESC, w.id DESC LIMIT 20 OFFSET " . ($page - 1) * 20, $params);
        View::render('withdrawals/index', ['title' => 'Withdrawals', 'filters' => $filters, 'result' => compact('rows', 'total', 'pages', 'page')]);
    }

    public function create(): void
    {
        $id = (int) old('member_id', (string) Request::int('member'));
        $member = $id ? Member::visible($id) : null;
        View::render('withdrawals/create', ['title' => 'New withdrawal request', 'member' => $member, 'available' => $member ? WithdrawalService::available($id) : 0, 'methods' => self::methods()]);
    }

    public static function methods(): array
    {
        return Database::pairs("SELECT id, name FROM payment_methods WHERE status='active' ORDER BY id");
    }

    /** Reads and checks the request form; used by staff and by the member portal. */
    public static function input(int $memberId): array
    {
        $check = (new Validator())->choice('type', 'full or partial', ['partial', 'full'])->number('method_id', 'Payment method', 1, 999)
            ->text('details', 'Payout account', 150, false)->text('reason', 'Reason', 255, false);
        if (Request::str('type') === 'partial') {
            $check->money('amount', 'Amount');
        }
        return $check->done() + ['member_id' => $memberId, 'amount' => 0];
    }

    public function store(): void
    {
        $member = Member::visible(Request::int('member_id'));
        $id = WithdrawalService::request(self::input((int) $member['id']));
        Session::flash('success', 'The withdrawal request is waiting for approval.');
        Response::redirect("/withdrawals/$id");
    }

    private function load(string $id): array
    {
        $request = Database::one(self::SELECT . ' WHERE w.id=?', [(int) $id]);
        if (!$request || (!Auth::can('members.view_all') && (int) $request['collector_id'] !== Auth::id())) {
            throw new HttpException(404, 'Withdrawal request not found.');
        }
        return $request;
    }

    public function show(string $id): void
    {
        $request = $this->load($id);
        View::render('withdrawals/show', [
            'title' => $request['request_no'], 'w' => $request, 'fee' => WithdrawalService::fee(Money::minor($request['amount'])),
            'available' => Money::minor($request['balance']) - WithdrawalService::reserved((int) $request['member_id'], (int) $request['id']),
        ]);
    }

    public function approve(string $id): void
    {
        $this->load($id);
        $in = (new Validator())->text('note', 'Note', 255, false)->done();
        WithdrawalService::approve((int) $id, $in['note']);
        Session::flash('success', 'Approved. The money is reserved until you record the payout.');
        Response::redirect("/withdrawals/$id");
    }

    public function reject(string $id): void
    {
        $this->load($id);
        $in = (new Validator())->text('reason', 'Reason', 255, true, 3)->done();
        WithdrawalService::reject((int) $id, $in['reason']);
        Session::flash('success', 'The request was rejected.');
        Response::redirect("/withdrawals/$id");
    }

    public function complete(string $id): void
    {
        $this->load($id);
        $in = (new Validator())->text('external_reference', 'Payout reference', 80, false)->done();
        WithdrawalService::complete((int) $id, $in['external_reference']);
        Session::flash('success', 'Payout recorded and the balance updated.');
        Response::redirect("/withdrawals/$id");
    }
}
