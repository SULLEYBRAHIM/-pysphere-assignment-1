<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Money;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\CampaignService;

final class CampaignController extends Controller
{
    public function index(Request $req): string
    {
        $status = $req->query('status', 'active');
        $where = in_array($status, ['active', 'closed'], true) ? 'WHERE c.status = ?' : '';
        $campaigns = $this->db->all(
            "SELECT c.*, f.name AS fund, COUNT(o.id) AS obligation_count,
                COALESCE(SUM(CASE WHEN o.status = 'open' THEN o.amount_due END), 0) AS due,
                COALESCE(SUM(p.paid), 0) AS paid
             FROM campaigns c
             JOIN funds f ON f.id = c.fund_id
             LEFT JOIN obligations o ON o.campaign_id = c.id
             LEFT JOIN (SELECT obligation_id, SUM(amount) paid FROM payments WHERE status = 'confirmed' GROUP BY obligation_id) p ON p.obligation_id = o.id
             $where GROUP BY c.id ORDER BY c.created_at DESC LIMIT 300",
            $where ? [$status] : []
        );
        $service = $this->app->service(CampaignService::class);
        $rate = $service->savingsRateFor(date('Y-m'));
        $nextRate = $service->savingsRateFor(date('Y-m', strtotime('first day of next month')));
        $welfareEvents = $this->db->pairs("SELECT id, CONCAT(title, ' (', DATE_FORMAT(event_date, '%d %b %Y'), ')') FROM welfare_events ORDER BY event_date DESC LIMIT 50");
        return $this->view('campaigns/index', [
            'title' => 'Contributions',
            'settings' => $this->app->settings,
        ] + compact('campaigns', 'rate', 'nextRate', 'welfareEvents', 'status'));
    }

    public function store(Request $req): never
    {
        $v = (new Validator($req))
            ->optional('title', 'Title', 180)
            ->in('category', 'contribution type', array_keys(CampaignService::CATEGORIES))
            ->date('due_date', 'Due date', false)
            ->id('welfare_event_id', 'welfare event', false)
            ->text('notes', 'Notes');
        if ($req->input('category') === 'monthly') {
            $v->month('period_month', 'Savings month');
        }
        if ($req->input('category') === 'other') {
            $v->money('amount', 'Amount')->in('basis', 'charging basis', ['member', 'household']);
        }
        $data = $v->validate();
        $id = $this->app->service(CampaignService::class)->create($data, $this->userId());
        $count = (int) $this->db->value('SELECT COUNT(*) FROM obligations WHERE campaign_id = ?', [$id]);
        $this->redirect('campaigns/show', ['id' => $id], "Campaign created with $count obligations.");
    }

    public function show(Request $req): string
    {
        $id = $req->int('id', true);
        $campaign = $this->findOr404(
            'SELECT c.*, f.name AS fund, u.full_name AS creator, w.title AS welfare_title
             FROM campaigns c JOIN funds f ON f.id = c.fund_id JOIN users u ON u.id = c.created_by
             LEFT JOIN welfare_events w ON w.id = c.welfare_event_id WHERE c.id = ?',
            [$id]
        );
        $filter = $req->query('show');
        $rows = $this->db->all(
            "SELECT o.id, o.amount_due, o.status, o.waived_reason, o.member_id, o.household_id,
                COALESCE(m.full_name, h.name) AS payer, m.membership_no,
                COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) AS paid,
                COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount END), 0) AS pending
             FROM obligations o
             LEFT JOIN members m ON m.id = o.member_id
             LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE o.campaign_id = ?
             GROUP BY o.id, o.amount_due, o.status, o.waived_reason, o.member_id, o.household_id, payer, m.membership_no
             ORDER BY payer",
            [$id]
        );
        $totals = ['due' => 0, 'paid' => 0, 'pending' => 0, 'settled' => 0, 'open' => 0];
        foreach ($rows as &$r) {
            $r['balance'] = $r['status'] === 'waived' ? 0 : max(0, Money::toPesewas($r['amount_due']) - Money::toPesewas($r['paid']));
            if ($r['status'] === 'open') {
                $totals['due'] += Money::toPesewas($r['amount_due']);
                $totals['paid'] += Money::toPesewas($r['paid']);
                $totals['pending'] += Money::toPesewas($r['pending']);
                $r['balance'] === 0 ? $totals['settled']++ : $totals['open']++;
            }
        }
        unset($r);
        if ($filter === 'unpaid') {
            $rows = array_values(array_filter($rows, fn ($r) => $r['balance'] > 0));
        } elseif ($filter === 'paid') {
            $rows = array_values(array_filter($rows, fn ($r) => $r['status'] === 'open' && $r['balance'] === 0));
        }
        return $this->view('campaigns/show', ['title' => $campaign['title']] + compact('campaign', 'rows', 'totals', 'filter'));
    }

    public function status(Request $req): never
    {
        $id = $req->int('id');
        $status = $req->input('status');
        $this->app->service(CampaignService::class)->setStatus($id, $status, $this->userId());
        $this->redirect('campaigns/show', ['id' => $id], $status === 'closed' ? 'Campaign closed. No further payments can be recorded.' : 'Campaign reopened.');
    }

    public function sync(Request $req): never
    {
        $id = $req->int('id');
        $n = $this->app->service(CampaignService::class)->syncObligations($id, $this->userId());
        $this->redirect('campaigns/show', ['id' => $id], $n ? "$n new obligations added." : 'Everyone eligible is already charged.', $n ? 'success' : 'info');
    }

    public function waive(Request $req): never
    {
        $id = $req->int('obligation_id');
        $campaign = (int) $this->db->value('SELECT campaign_id FROM obligations WHERE id = ?', [$id]);
        $this->app->service(CampaignService::class)->waive($id, $req->input('reason'), $this->userId());
        $this->redirect('campaigns/show', ['id' => $campaign], 'Obligation waived.');
    }
}
