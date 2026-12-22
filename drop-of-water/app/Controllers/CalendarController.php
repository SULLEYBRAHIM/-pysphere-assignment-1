<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Dates;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Member;
use App\Services\CalendarService;

final class CalendarController
{
    public function index(): void
    {
        $month = CalendarService::cleanMonth(Request::str('month'));
        $id = Request::int('member');
        if ($id) {
            $member = Member::visible($id);
            View::render('calendar/member', ['title' => 'Contribution calendar', 'member' => $member, 'month' => $month, 'days' => CalendarService::month($member, $month), 'base' => '/calendar']);
            return;
        }
        $result = Member::search(['q' => Request::str('q'), 'status' => ''], Request::int('page', 1), 25);
        View::render('calendar/board', ['title' => 'Contribution calendar', 'month' => $month, 'result' => $result, 'board' => CalendarService::board($result['rows'], $month), 'q' => Request::str('q')]);
    }

    public function day(string $id, string $date): void
    {
        $member = Member::visible((int) $id);
        if (!Dates::valid($date)) {
            throw new HttpException(404);
        }
        $day = CalendarService::day($member, $date);
        $day['receipt'] = $day['receipt'] && (Auth::isMember() || Auth::can('transactions.view')) ? url('/receipts/' . $day['receipt']) : null;
        Response::json($day);
    }
}
