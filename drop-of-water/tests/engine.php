<?php
/** Calculation engine tests. No database needed:  php tests/engine.php */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
require __DIR__ . '/lib.php';

use App\Core\Dates;
use App\Core\Money;
use App\Services\ContributionCalendar;
use App\Services\CoverageEngine;

function calendar(array $rates, array $statuses = [], array $policies = [], array $holidays = []): ContributionCalendar
{
    return new ContributionCalendar(array_map(static fn ($r) => ['from' => $r[0], 'amount' => $r[1], 'created' => $r[2] ?? '2000-01-01 00:00:00', 'superseded' => $r[3] ?? null], $rates),
        array_map(static fn ($s) => ['from' => $s[0], 'active' => $s[1]], $statuses), $policies, $holidays);
}

/** Pays and returns [days, expiry, next payment, credit, paid dates]. */
function pay(int $amount, string $start, ContributionCalendar $c, array $paid = [], int $credit = 0): array
{
    $r = CoverageEngine::allocate($amount, $credit, $start, $paid, $c);
    $all = $paid + $r['days'];
    $p = CoverageEngine::position($start, $all, $c);
    return [count($r['days']), $p['expiry'], $p['next'], $r['credit'], $all];
}

$ten = calendar([['2000-01-01', 1000]]);

section('The worked examples in the specification');
$a = pay(5000, '2026-12-21', $ten);
same([5, '2026-12-25', '2026-12-26', 0], array_slice($a, 0, 4), 'GH₵50 on 21 Dec covers 21-25 Dec');
$b = pay(3000, '2026-12-21', $ten, $a[4]);
same([3, '2026-12-28', '2026-12-29', 0], array_slice($b, 0, 4), 'GH₵30 paid early extends to 28 Dec');
$c = pay(2500, '2026-12-21', $ten);
same([2, '2026-12-22', '2026-12-23', 500], array_slice($c, 0, 4), 'GH₵25 covers two days and keeps GH₵5');
$d = pay(500, '2026-12-21', $ten, $c[4], 500);
same([1, '2026-12-23', '2026-12-24', 0], array_slice($d, 0, 4), 'The GH₵5 credit joins the next GH₵5');

section('Small, exact and zero amounts');
same([0, null, '2026-12-21', 999], array_slice(pay(999, '2026-12-21', $ten), 0, 4), 'One pesewa short covers nothing');
same([1, '2026-12-21', '2026-12-22', 0], array_slice(pay(1000, '2026-12-21', $ten), 0, 4), 'Exactly one day');
same([3, '2026-12-23', '2026-12-24', 1], array_slice(pay(1000, '2026-12-21', calendar([['2000-01-01', 333]])), 0, 4), 'GH₵10 at GH₵3.33 leaves one pesewa');

section('Month end, year end and leap years');
same('2027-01-04', pay(10000, '2026-12-26', $ten)[1], '10 days from 26 Dec cross the year end');
same('2026-02-01', pay(3000, '2026-01-30', $ten)[1], '3 days from 30 Jan cross the month end');
same('2027-03-01', pay(3000, '2027-02-27', $ten)[1], 'February has 28 days in 2027');
same('2028-02-29', pay(3000, '2028-02-27', $ten)[1], 'February has 29 days in 2028');
same('2028-03-01', pay(3000, '2028-02-27', $ten)[2], 'Next payment after leap day');
same('2100-03-01', pay(2000, '2100-02-28', $ten)[1], '2100 is not a leap year');
same('2027-12-31', pay(365000, '2027-01-01', $ten)[1], '365 days fill 2027');
same('2028-12-30', pay(365000, '2028-01-01', $ten)[1], '365 days leave one over in 2028');

section('Weeks and calendar months');
same('2026-12-27', CoverageEngine::periodEnd('2026-12-21', 'weeks', 1), 'One week is seven days');
same('2027-01-20', CoverageEngine::periodEnd('2026-12-21', 'months', 1), 'One month over the year end');
same('2027-02-27', CoverageEngine::periodEnd('2027-01-31', 'months', 1), 'A month from 31 January');
same('2028-02-28', CoverageEngine::periodEnd('2028-01-31', 'months', 1), 'A month from 31 January in a leap year');
same('2028-02-28', Dates::addMonths('2027-02-28', 12), 'A year on from 28 Feb');
same('2027-02-28', Dates::addMonths('2028-02-29', -12), 'A year back from leap day');
same(28000, CoverageEngine::costThrough('2027-02-01', CoverageEngine::periodEnd('2027-02-01', 'months', 1), [], $ten), 'February 2027 costs 28 days');
same(29000, CoverageEngine::costThrough('2028-02-01', CoverageEngine::periodEnd('2028-02-01', 'months', 1), [], $ten), 'February 2028 costs 29 days');

section('Missed days are paid oldest first');
$paid = pay(3000, '2026-12-01', $ten)[4]; // 1-3 Dec
$missed = CoverageEngine::missedDays('2026-12-04', '2026-12-10', $paid, $ten);
same([6, 6000, '2026-12-04'], [count($missed), array_sum($missed), array_key_first($missed)], 'Six days missed by 10 Dec; today is not one of them');
$r = pay(4000, '2026-12-01', $ten, $paid);
same([4, '2026-12-07', '2026-12-08'], array_slice($r, 0, 3), 'Four days clear 4-7 Dec');
same([7, '2026-12-10', '2026-12-11'], array_slice(pay(7000, '2026-12-01', $ten, $paid), 0, 3), 'Seven days clear arrears and cover today');
$gap = $paid + ['2026-12-05' => 1, '2026-12-06' => 1];
$r = CoverageEngine::allocate(2000, 0, '2026-12-01', $gap, $ten);
same(['2026-12-04', '2026-12-07'], array_keys($r['days']), 'A gap is filled first and paid days are never charged again');
same(['expiry' => '2026-12-03', 'next' => '2026-12-04'], CoverageEngine::position('2026-12-01', $gap, $ten), 'Expiry stops at the first gap');

section('Rate changes');
$rise = calendar([['2000-01-01', 1000], ['2026-12-24', 1500]]);
same([5, '2026-12-25', '2026-12-26', 0], array_slice(pay(6000, '2026-12-21', $rise), 0, 4), 'Three days at GH₵10 and two at GH₵15');
$missed = CoverageEngine::missedDays('2026-12-22', '2026-12-26', [], $rise);
same([1000, 1000, 1500, 1500], array_values($missed), 'Old arrears keep the old rate');
$old = calendar([['2000-01-01', 1000, '2026-01-01 00:00:00'], ['2026-12-24', 1500, '2026-12-22 09:00:00']]);
same(1000, $old->rateOn('2026-12-30', '2026-12-21 10:00:00'), 'A payment made before the change is re-applied at its own rate');
same(1500, $old->rateOn('2026-12-30', '2026-12-22 10:00:00'), 'A payment made after the change uses the new rate');
$redone = calendar([['2000-01-01', 1000], ['2026-12-24', 1500, '2026-12-01 00:00:00', '2026-12-02 00:00:00'], ['2026-12-24', 1200, '2026-12-02 00:00:00']]);
same(1200, $redone->rateOn('2026-12-25'), 'A superseded rate is ignored');

section('Inactive periods, working days and holidays');
$paused = calendar([['2000-01-01', 1000]], [['2026-12-01', true], ['2026-12-05', false], ['2026-12-10', true]]);
same(['2026-12-04', '2026-12-10'], array_keys(CoverageEngine::allocate(2000, 0, '2026-12-04', [], $paused)['days']), 'Suspended days are skipped');
same(3, count(CoverageEngine::missedDays('2026-12-04', '2026-12-12', [], $paused)), 'Suspended days are never owed');
same(null, CoverageEngine::nextUnpaid('2026-12-05', [], calendar([['2000-01-01', 1000]], [['2026-12-01', false]])), 'An inactive account owes nothing');
$weekdays = [['from' => '2000-01-01', 'days' => [1, 2, 3, 4, 5], 'holidays' => false]];
$c = calendar([['2000-01-01', 1000]], [], $weekdays, ['2026-12-25']);
$r = pay(5000, '2026-12-21', $c);
same([5, '2026-12-28', '2026-12-29'], array_slice($r, 0, 3), 'Weekend and Christmas do not count under a weekday policy');
$from = calendar([['2000-01-01', 1000]], [], [['from' => '2000-01-01', 'days' => [1, 2, 3, 4, 5, 6, 7], 'holidays' => true], ['from' => '2026-12-26', 'days' => [1, 2, 3, 4, 5], 'holidays' => true]]);
same([true, false], [$from->isDue('2026-12-20'), $from->isDue('2026-12-27')], 'A new policy leaves earlier Sundays alone');

section('Limits');
try {
    CoverageEngine::allocate(100000000, 0, '2026-01-01', [], calendar([['2000-01-01', 100]]));
    same('refused', 'accepted', 'A payment of over ten years is refused');
} catch (App\Core\RuleException $e) {
    same(true, true, 'A payment of over ten years is refused');
}

section('Every amount from 0.01 to 60.00 obeys the formulas');
$bad = 0;
for ($amount = 1; $amount <= 6000; $amount++) {
    [$days, $expiry, $next, $credit] = pay($amount, '2026-12-21', $ten);
    $bad += $days !== intdiv($amount, 1000) || $credit !== $amount % 1000 || $next !== Dates::add('2026-12-21', $days) || $expiry !== ($days ? Dates::add('2026-12-21', $days - 1) : null) ? 1 : 0;
}
same(0, $bad, 'days = floor(amount / rate), expiry = start + days - 1, next = expiry + 1');

section('Money parsing');
same([125050, 1000, 5, null, null, null, null], array_map([Money::class, 'parse'], ['1,250.50', '10', '0.05', '-5', '1.234', 'ten', '1e5']), 'Only plain positive amounts are accepted');
same(['0.05', '-12.30', '1000000.00'], [Money::decimal(5), Money::decimal(-1230), Money::decimal(100000000)], 'Pesewas to DECIMAL');
same([-1230, 1999], [Money::minor('-12.30'), Money::minor('19.99')], 'DECIMAL to pesewas');

finish();
