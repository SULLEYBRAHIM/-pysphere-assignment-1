<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Member;
use App\Models\Transaction;
use App\Services\ContributionService;
use App\Services\MemberLedger;

final class ContributionController
{
    private const PERIODS = ['amount', 'days', 'weeks', 'months', 'until', 'arrears'];

    public function create(): void
    {
        $id = (int) old('member_id', (string) Request::int('member'));
        $member = $id ? Member::visible($id) : null;
        View::render('contributions/create', [
            'title' => 'Record a contribution', 'member' => $member, 'owed' => $member ? MemberLedger::outstanding([$id])[$id] : null,
            'rate' => $member ? Money::format(MemberLedger::calendar($id)->rateOn(Clock::today())) : null,
            'methods' => Database::all("SELECT * FROM payment_methods WHERE status='active' ORDER BY id"),
        ]);
    }

    /** Live preview: the same engine as the real posting, nothing saved. */
    public function quote(): void
    {
        $id = Request::int('member_id');
        Member::visible($id);
        $q = ContributionService::quote($id, [
            'type' => Request::str('period_type'), 'quantity' => Request::int('quantity', 1), 'until' => Request::str('until'), 'amount' => Money::parse(Request::str('amount')) ?? 0,
        ], Request::date('date'));
        Response::json([
            'amount' => Money::decimal($q['amount']), 'amount_text' => Money::format($q['amount']), 'days' => $q['days'], 'days_text' => plural($q['days'], 'day'),
            'range' => $q['days'] ? fdate($q['from']) . ($q['days'] > 1 ? ' to ' . fdate($q['to']) : '') : 'No full day yet',
            'previous' => fdate($q['previous_expiry']), 'expiry' => fdate($q['new_expiry']), 'next' => fdate($q['next']), 'rate' => Money::format($q['rate']),
            'credit_before' => $q['credit_before'] > 0 ? Money::format($q['credit_before']) : '', 'credit_after' => Money::format($q['credit_after']),
            'arrears' => $q['arrears_days'] ? plural($q['arrears_cleared'], 'missed day') . ' of ' . $q['arrears_days'] . ' cleared first' : '',
        ]);
    }

    public function store(): void
    {
        $member = Member::visible(Request::int('member_id'));
        $check = (new Validator())->money('amount', 'Amount')->number('method_id', 'Payment method', 1, 999)->text('external_reference', 'Reference', 80, false)
            ->text('notes', 'Notes', 255, false)->choice('period_type', 'what the payment is for', self::PERIODS)->text('_once', 'Form token', 64);
        $date = Clock::today();
        if (Request::str('date') !== '' && Request::str('date') !== $date) {
            if (!Auth::can('contributions.backdate')) {
                throw new RuleException('You can only record payments for today.', ['date' => 'Your account can only use today.']);
            }
            $check->date('date', 'Payment date', $member['registration_date'], $date);
            $date = Request::str('date');
        }
        $in = $check->done();
        $id = ContributionService::record([
            'member_id' => (int) $member['id'], 'amount' => $in['amount'], 'method_id' => $in['method_id'], 'date' => $date, 'external_reference' => $in['external_reference'], 'notes' => $in['notes'],
            'period_type' => $in['period_type'], 'period_quantity' => in_array($in['period_type'], ['days', 'weeks', 'months'], true) ? Request::int('quantity', 1) : null,
            'once' => $in['_once'], 'confirm_duplicate' => Request::bool('confirm_duplicate'),
        ]);
        $transaction = Transaction::find($id);
        if ($transaction['receipt_id']) {
            Session::flash('success', money($transaction['amount']) . " recorded for {$transaction['member_name']}. Paid up to " . fdate($transaction['new_expiry']) . '.');
            Response::redirect('/receipts/' . $transaction['receipt_id']);
        }
        Session::flash('info', 'The payment is saved and waiting for approval.');
        Response::redirect("/transactions/$id");
    }
}
