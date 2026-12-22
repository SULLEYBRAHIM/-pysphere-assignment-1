<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\View;
use App\Models\Member;
use App\Models\Transaction;
use App\Services\CalendarService;
use App\Services\MemberLedger;
use App\Services\PlanService;
use App\Services\WithdrawalService;

/** The member's own pages. The member ID always comes from the session. */
final class PortalController
{
    private function me(): array
    {
        return Member::visible(Auth::memberId());
    }

    public function home(): void
    {
        $m = $this->me();
        $id = (int) $m['id'];
        $today = Clock::today();
        View::render('portal/home', [
            'title' => 'My savings', 'm' => $m, 'owed' => MemberLedger::outstanding([$id])[$id], 'available' => WithdrawalService::available($id), 'plan' => PlanService::current($id),
            'days_paid' => (int) Database::value("SELECT COUNT(*) FROM daily_contribution_records WHERE member_id=? AND status='paid'", [$id]),
            'days_left' => $m['covered_until'] && $m['covered_until'] >= $today ? Dates::diff($today, $m['covered_until']) + 1 : 0,
            'recent' => Transaction::search(['member' => $id], 1, 5)['rows'], 'days' => CalendarService::month($m, substr($today, 0, 7)), 'month' => substr($today, 0, 7),
        ]);
    }

    public function contributions(): void
    {
        $m = $this->me();
        $filters = ['member' => (int) $m['id'], 'type' => Request::str('type'), 'from' => Request::date('from'), 'to' => Request::date('to')];
        View::render('portal/contributions', ['title' => 'Contribution history', 'm' => $m, 'filters' => $filters, 'result' => Transaction::search($filters, Request::int('page', 1), 20)]);
    }

    public function calendar(): void
    {
        $m = $this->me();
        $month = CalendarService::cleanMonth(Request::str('month'));
        View::render('calendar/member', ['title' => 'My calendar', 'member' => $m, 'month' => $month, 'days' => CalendarService::month($m, $month), 'base' => '/my/calendar']);
    }

    public function withdrawals(): void
    {
        $m = $this->me();
        View::render('portal/withdrawals', [
            'title' => 'Withdrawals', 'm' => $m, 'available' => WithdrawalService::available((int) $m['id']), 'methods' => WithdrawalController::methods(),
            'rows' => Database::all('SELECT w.*, pm.name AS method_name, d.net_amount, d.charge_amount, r.id AS receipt_id FROM withdrawal_requests w JOIN payment_methods pm ON pm.id=w.payment_method_id LEFT JOIN withdrawals d ON d.request_id=w.id LEFT JOIN receipts r ON r.transaction_id=d.transaction_id WHERE w.member_id=? ORDER BY w.id DESC', [$m['id']]),
        ]);
    }

    public function requestWithdrawal(): void
    {
        WithdrawalService::request(WithdrawalController::input(Auth::memberId()));
        Session::flash('success', 'Your request was sent. You will get a message when it is reviewed.');
        Response::redirect('/my/withdrawals');
    }

    public function cancelWithdrawal(string $id): void
    {
        WithdrawalService::cancel((int) $id, Auth::memberId());
        Session::flash('success', 'Your request was cancelled.');
        Response::redirect('/my/withdrawals');
    }

    public function statement(): void
    {
        Response::redirect('/statements/' . Auth::memberId());
    }

    public function profile(): void
    {
        $m = $this->me();
        View::render('portal/profile', ['title' => 'My details', 'm' => $m, 'plan' => PlanService::current((int) $m['id'])]);
    }
}
