<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Models\Member;
use App\Services\StatementService;

/** Statements for staff (any member they can see) and for members (their own). */
final class StatementController
{
    public function show(string $id): void
    {
        $member = Member::visible((int) $id);
        $period = Request::str('period', 'monthly');
        $period = isset(StatementService::PERIODS[$period]) ? $period : 'monthly';
        $date = Request::date('date', Clock::today());
        [$from, $to] = StatementService::range($period, $date, Request::date('from', $date), Request::date('to', $date));
        $statement = StatementService::build((int) $id, $from, $to);
        $name = "statement-{$member['member_no']}-$from-$to";
        if (Request::str('export') === 'pdf') {
            Response::download(StatementService::pdf($member, $statement), "$name.pdf", 'application/pdf');
        }
        if (Request::str('export') === 'csv') {
            $plain = static fn (?int $v) => $v === null ? '' : Money::decimal($v);
            $rows = [['Member', $member['full_name'], $member['member_no']], ['Period', $from, $to], ['Date', 'Reference', 'Description', 'Money in', 'Money out', 'Balance'], [$from, '', 'Opening balance', '', '', $plain($statement['opening'])]];
            foreach ($statement['lines'] as $line) {
                $rows[] = [$line['date'], $line['reference'], $line['description'], $plain($line['in']), $plain($line['out']), $plain($line['balance'])];
            }
            $rows[] = [$to, '', 'Closing balance', $plain($statement['in']), $plain($statement['out']), $plain($statement['closing'])];
            Response::csv($rows, "$name.csv");
        }
        View::render('statements/show', ['title' => 'Account statement', 'member' => $member, 's' => $statement, 'table' => StatementService::table($statement), 'period' => $period, 'date' => $date, 'mine' => Auth::isMember()]);
    }
}
