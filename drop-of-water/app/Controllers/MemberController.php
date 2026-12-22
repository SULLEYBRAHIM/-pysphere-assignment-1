<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Member;
use App\Models\Transaction;
use App\Models\User;
use App\Services\MemberLedger;
use App\Services\MemberService;
use App\Services\PlanService;
use App\Services\WithdrawalService;

final class MemberController
{
    public const POSITIONS = ['' => 'Any standing', 'advance' => 'Paid in advance', 'expires_today' => 'Expires today', 'due_tomorrow' => 'Due tomorrow', 'due_today' => 'Due today', 'overdue' => 'Overdue', 'not_started' => 'Not started'];

    public function index(): void
    {
        $filters = ['q' => Request::str('q'), 'status' => Request::str('status'), 'position' => Request::str('position'), 'collector' => Request::int('collector')];
        $result = Member::search($filters, Request::int('page', 1));
        View::render('members/index', [
            'title' => 'Members', 'filters' => $filters, 'result' => $result, 'collectors' => User::collectors(),
            'outstanding' => MemberLedger::outstanding(array_map(static fn ($m) => (int) $m['id'], $result['rows'])),
        ]);
    }

    /** JSON for the member picker on payment forms. */
    public function search(): void
    {
        $rows = Member::search(['q' => Request::str('q'), 'status' => 'Active'], 1, 8)['rows'];
        Response::json(['members' => array_map(static fn ($m) => [
            'id' => (int) $m['id'], 'name' => $m['full_name'], 'no' => $m['member_no'], 'phone' => $m['phone'], 'standing' => Member::position($m)[1], 'paid_to' => fdate($m['covered_until']),
        ], $rows)]);
    }

    public function create(): void
    {
        View::render('members/form', ['title' => 'Register a member', 'member' => null, 'plans' => PlanService::all(true), 'collectors' => User::collectors()]);
    }

    /** Checks shared by registration and editing. */
    private function profile(): Validator
    {
        $today = Clock::today();
        $check = (new Validator())->text('full_name', 'Full name', 120, true, 3)->choice('gender', 'a gender', ['Male', 'Female'])
            ->date('date_of_birth', 'Date of birth', '1900-01-01', Dates::addMonths($today, -12 * 5))
            ->phone('phone', 'Phone number')->email('email')->text('address', 'Residential address', 255)->text('occupation', 'Occupation', 100, false)
            ->text('next_of_kin', 'Next of kin', 120)->phone('next_of_kin_contact', 'Next of kin contact');
        if (Auth::can('members.view_all')) {
            $check->choice('collector_id', 'a collector', array_keys(User::collectors()), false);
        }
        return $check;
    }

    public function store(): void
    {
        $today = Clock::today();
        $check = $this->profile()->date('registration_date', 'Registration date', '2000-01-01', $today)
            ->choice('plan_id', 'a contribution plan', array_merge(['custom'], array_column(PlanService::all(true), 'id')))
            ->choice('start_mode', 'when contributions start', ['fixed', 'first_payment']);
        if (Request::str('plan_id') === 'custom') {
            $check->money('daily_amount', 'Daily amount', 100, true, 1000000);
        }
        if (Request::str('start_mode') !== 'first_payment') {
            $check->date('start_date', 'Contribution start date', Request::date('registration_date'), Dates::addMonths($today, 12));
        }
        $in = $check->done();
        $in['plan_id'] = $in['plan_id'] === 'custom' ? null : (int) $in['plan_id'];
        $in += ['daily_amount' => 0, 'start_date' => null, 'collector_id' => Auth::id()]; // collectors register for themselves
        $in['portal'] = Request::bool('portal');
        $result = MemberService::register($in, MemberService::upload('photo'));
        Session::flash('success', "{$in['full_name']} is registered as {$result['member_no']}.");
        if ($result['password']) {
            $_SESSION['new_login'] = ['name' => $in['full_name'], 'username' => $result['member_no'], 'password' => $result['password']];
        }
        Response::redirect('/members/' . $result['id']);
    }

    public function show(string $id): void
    {
        $member = Member::visible((int) $id);
        $mid = (int) $member['id'];
        View::render('members/show', [
            'title' => $member['full_name'], 'm' => $member, 'plan' => PlanService::current($mid), 'owed' => MemberLedger::outstanding([$mid])[$mid],
            'available' => WithdrawalService::available($mid), 'reserved' => WithdrawalService::reserved($mid),
            'transactions' => Transaction::search(['member' => $mid], 1, 10)['rows'], 'days_paid' => (int) Database::value("SELECT COUNT(*) FROM daily_contribution_records WHERE member_id=? AND status='paid'", [$mid]),
            'statuses' => Member::statusHistory($mid), 'plans' => Member::planHistory($mid), 'plan_options' => can('members.plan') ? PlanService::all(true) : [],
            'transitions' => MemberService::transitions($member['status']), 'new_login' => Session::pull('new_login'),
        ]);
    }

    public function edit(string $id): void
    {
        $member = Member::visible((int) $id);
        View::render('members/form', ['title' => 'Edit ' . $member['full_name'], 'member' => $member, 'plans' => [], 'collectors' => User::collectors()]);
    }

    public function update(string $id): void
    {
        $member = Member::visible((int) $id);
        $in = $this->profile()->done() + ['collector_id' => $member['collector_id']];
        MemberService::update((int) $id, $in, MemberService::upload('photo'));
        Session::flash('success', 'Member details saved.');
        Response::redirect("/members/$id");
    }

    public function status(string $id): void
    {
        Member::visible((int) $id);
        $in = (new Validator())->choice('status', 'a status', array_keys(Member::STATUSES))->text('reason', 'Reason', 255, true, 3)->done();
        MemberService::changeStatus((int) $id, $in['status'], $in['reason']);
        Session::flash('success', "The account is now {$in['status']}.");
        Response::redirect("/members/$id");
    }

    public function plan(string $id): void
    {
        Member::visible((int) $id);
        $check = (new Validator())->choice('plan_id', 'a plan', array_merge(['custom'], array_column(PlanService::all(true), 'id')))
            ->date('effective_from', 'Start date', Clock::today())->text('plan_reason', 'Reason', 255, false);
        if (Request::str('plan_id') === 'custom') {
            $check->money('daily_amount', 'Daily amount', 100, true, 1000000);
        }
        $in = $check->done();
        PlanService::assign((int) $id, $in['plan_id'] === 'custom' ? null : (int) $in['plan_id'], $in['daily_amount'] ?? 0, $in['effective_from'], $in['plan_reason']);
        Session::flash('success', 'The new daily amount applies to unpaid days from ' . fdate($in['effective_from']) . '.');
        Response::redirect("/members/$id");
    }

    public function login(string $id): void
    {
        $member = Member::visible((int) $id);
        $password = MemberService::createLogin((int) $id);
        $_SESSION['new_login'] = ['name' => $member['full_name'], 'username' => $member['member_no'], 'password' => $password];
        Response::redirect("/members/$id");
    }

    public function charge(string $id): void
    {
        Member::visible((int) $id);
        $in = (new Validator())->money('charge_amount', 'Charge')->text('charge_reason', 'Reason', 200, true, 3)->text('_once', 'Form token', 64)->done();
        WithdrawalService::charge((int) $id, $in['charge_amount'], $in['charge_reason'], $in['_once']);
        Session::flash('success', Money::format($in['charge_amount']) . ' was charged to the account.');
        Response::redirect("/members/$id");
    }

    /** Pictures live outside the web folder, so each request is checked. */
    public function photo(string $id): void
    {
        $member = Member::visible((int) $id);
        $path = BASE_PATH . '/storage/uploads/' . basename((string) $member['photo']);
        if (!$member['photo'] || !is_file($path)) {
            throw new HttpException(404);
        }
        self::image($path);
    }

    public static function image(string $path): void
    {
        $types = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        header('Content-Type: ' . ($types[pathinfo($path, PATHINFO_EXTENSION)] ?? 'application/octet-stream'));
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: private, max-age=86400');
        readfile($path);
    }
}
