<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Money;
use App\Core\Request;
use App\Core\Response;
use App\Core\RuleException;
use App\Core\Session;
use App\Core\Validator;
use App\Core\View;
use App\Models\Member;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Audit;
use App\Services\ReportService;
use App\Services\StatementService;

final class ReportController
{
    public function index(): void
    {
        View::render('reports/index', ['title' => 'Reports']);
    }

    public function show(string $slug): void
    {
        if (!isset(ReportService::REPORTS[$slug])) {
            throw new HttpException(404, 'Report not found.');
        }
        if ($slug === 'audit') {
            Auth::require('audit.view');
        }
        // Each report opens on a period that suits it.
        $year = substr(Clock::today(), 0, 4);
        [$from, $to] = in_array($slug, ['monthly-collections', 'annual-collections'], true) ? ["$year-01-01", "$year-12-31"] : StatementService::range('monthly', Clock::today());
        if ($slug === 'annual-collections') {
            $from = ((int) $year - 4) . '-01-01';
        }
        $filters = [
            'from' => Request::date('from', $from), 'to' => Request::date('to', $to), 'member' => Request::int('member'), 'collector' => Request::int('collector'),
            'method' => Request::int('method'), 'status' => Request::str('status'),
        ];
        if ($filters['from'] > $filters['to']) {
            throw new RuleException('The start date must come before the end date.');
        }
        if ($filters['member']) {
            Member::visible($filters['member']);
        }
        if (!Auth::can('members.view_all')) {
            $filters['collector'] = Auth::id(); // limited staff only ever see their own figures
        }
        $statuses = ['status' => Transaction::STATUSES, 'request_status' => WithdrawalController::STATUSES, 'member_status' => Member::STATUSES];
        $options = [];
        foreach (ReportService::REPORTS[$slug][2] as $name) {
            $options = $statuses[$name] ?? $options;
        }
        if (!isset($options[$filters['status']])) {
            $filters['status'] = '';
        }
        $report = ReportService::build($slug, $filters);
        $file = "$slug-" . (in_array('dates', ReportService::REPORTS[$slug][2], true) ? "{$filters['from']}-{$filters['to']}" : Clock::today());
        if (Request::str('export') !== '') {
            Audit::log('report.exported', "Exported the {$report['title']} report ({$report['sub']})", 'report');
        }
        if (Request::str('export') === 'csv') {
            Response::csv(ReportService::csv($report), "$file.csv");
        }
        if (Request::str('export') === 'pdf') {
            Response::download(ReportService::pdf($report), "$file.pdf", 'application/pdf');
        }
        View::render('reports/show', [
            'title' => $report['title'], 'slug' => $slug, 'r' => ReportService::format($report), 'filters' => $filters, 'uses' => ReportService::REPORTS[$slug][2], 'statuses' => $options,
            'collectors' => User::collectors(), 'methods' => Database::pairs('SELECT id, name FROM payment_methods ORDER BY id'),
            'member' => $filters['member'] ? Member::find($filters['member']) : null,
        ]);
    }

    public function reconcile(): void
    {
        $in = (new Validator())->choice('user_id', 'a staff member', array_keys(User::collectors()))->date('recon_date', 'Date', null, Clock::today())
            ->money('counted', 'Cash counted', 0)->text('recon_notes', 'Notes', 255, false)->done();
        $expected = ReportService::expectedCash((int) $in['user_id'], $in['recon_date']);
        if ($expected !== $in['counted'] && $in['recon_notes'] === '') {
            throw new RuleException('Expected ' . Money::format($expected) . '. Add a note explaining the difference.', ['recon_notes' => 'Needed because the count differs from ' . Money::format($expected) . '.']);
        }
        Database::run('INSERT INTO cash_reconciliations (user_id, recon_date, expected_amount, counted_amount, notes, recorded_by, created_at) VALUES (?,?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE expected_amount=VALUES(expected_amount), counted_amount=VALUES(counted_amount), notes=VALUES(notes), recorded_by=VALUES(recorded_by), created_at=VALUES(created_at)',
            [$in['user_id'], $in['recon_date'], Money::decimal($expected), Money::decimal($in['counted']), $in['recon_notes'], Auth::id(), Clock::now()]);
        Audit::log('cash.reconciled', 'Counted ' . Money::format($in['counted']) . ' against ' . Money::format($expected) . ' for ' . fdate($in['recon_date']), 'user', (int) $in['user_id']);
        Session::flash('success', $expected === $in['counted'] ? 'Cash balanced.' : 'Saved with a difference of ' . Money::format($in['counted'] - $expected) . '.');
        Response::redirect('/reports/reconciliation');
    }
}
