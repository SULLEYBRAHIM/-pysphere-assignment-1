<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Transaction;
use App\Services\ContributionService;
use App\Services\WithdrawalService;

final class TransactionController
{
    public function index(): void
    {
        $filters = [
            'q' => Request::str('q'), 'type' => Request::str('type'), 'status' => Request::str('status'), 'method' => Request::int('method'), 'from' => Request::date('from'), 'to' => Request::date('to'),
            'mine' => Auth::can('members.view_all') ? 0 : Auth::id(),
        ];
        View::render('transactions/index', [
            'title' => 'Transactions', 'filters' => $filters, 'result' => Transaction::search($filters, Request::int('page', 1)),
            'methods' => Database::pairs('SELECT id, name FROM payment_methods ORDER BY id'),
        ]);
    }

    /** A collector sees entries of assigned members and entries they recorded. */
    public static function visible(int $id): array
    {
        $t = Transaction::find($id);
        $user = Auth::user();
        $allowed = $t && (Auth::isMember() ? (int) $t['member_id'] === (int) $user['member_id']
            : Auth::can('transactions.view') && (Auth::can('members.view_all') || (int) $t['collector_id'] === Auth::id() || (int) $t['recorded_by'] === Auth::id()));
        if (!$allowed) {
            throw new HttpException(404, 'Transaction not found.');
        }
        return $t;
    }

    public function show(string $id): void
    {
        $t = self::visible((int) $id);
        View::render('transactions/show', [
            'title' => $t['reference'], 't' => $t,
            'reversal' => Database::one('SELECT * FROM transactions WHERE reversal_of=?', [$t['id']]),
            'original' => $t['reversal_of'] ? Database::one('SELECT * FROM transactions WHERE id=?', [$t['reversal_of']]) : null,
            'allocations' => $t['type'] === 'contribution' ? Database::all('SELECT a.* FROM contribution_allocations a JOIN contributions c ON c.id=a.contribution_id WHERE c.transaction_id=? ORDER BY a.id', [$t['id']]) : [],
            'fee_of' => $t['type'] === 'charge' ? Database::value("SELECT transaction_id FROM withdrawals WHERE charge_transaction_id=?", [$t['id']]) : null,
        ]);
    }

    public function approve(string $id): void
    {
        self::visible((int) $id);
        ContributionService::approve((int) $id);
        Session::flash('success', 'Approved. The contribution days are now covered.');
        Response::redirect("/transactions/$id");
    }

    public function reject(string $id): void
    {
        self::visible((int) $id);
        $in = (new Validator())->text('reason', 'Reason', 255, true, 3)->done();
        ContributionService::reject((int) $id, $in['reason']);
        Session::flash('success', 'The payment was rejected. No days were covered.');
        Response::redirect("/transactions/$id");
    }

    public function reverse(string $id): void
    {
        $t = self::visible((int) $id);
        $in = (new Validator())->text('reason', 'Reason', 255, true, 5)->done();
        $t['type'] === 'contribution' ? ContributionService::reverse((int) $id, $in['reason']) : WithdrawalService::reverse((int) $id, $in['reason']);
        Session::flash('success', "{$t['reference']} was reversed. Both entries stay in the history.");
        Response::redirect("/transactions/$id");
    }
}
