<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\MemberService;

final class HouseholdController extends Controller
{
    public function index(Request $req): string
    {
        $q = $req->query('q');
        $params = $q !== '' ? ["%$q%", "%$q%"] : [];
        $where = $q !== '' ? 'WHERE h.name LIKE ? OR h.branch LIKE ?' : '';
        $households = $this->db->all(
            "SELECT h.*, m.full_name AS head, COUNT(hm.member_id) AS member_count
             FROM households h
             LEFT JOIN members m ON m.id = h.head_member_id
             LEFT JOIN household_members hm ON hm.household_id = h.id
             $where GROUP BY h.id ORDER BY h.active DESC, h.name",
            $params
        );
        $memberOptions = $this->memberOptions();
        return $this->view('households/index', ['title' => 'Households'] + compact('households', 'memberOptions'));
    }

    private function memberOptions(): array
    {
        return $this->db->pairs("SELECT id, CONCAT(full_name, ' (', membership_no, ')') FROM members WHERE status <> 'deceased' ORDER BY full_name");
    }

    private function validated(Request $req): array
    {
        return (new Validator($req))
            ->required('name', 'Household name', 160)
            ->optional('branch', 'Branch', 160)
            ->id('head_member_id', 'head of household', false)
            ->phone('phone', 'Phone')
            ->text('notes', 'Notes')
            ->validate();
    }

    public function store(Request $req): never
    {
        $id = $this->app->service(MemberService::class)->saveHousehold(null, $this->validated($req), $this->userId());
        $this->redirect('households/show', ['id' => $id], 'Household created.');
    }

    public function update(Request $req): never
    {
        $id = $req->int('id');
        $this->findOr404('SELECT id FROM households WHERE id = ?', [$id]);
        $data = $this->validated($req) + ['active' => $req->bool('active') ? 1 : 0];
        $this->app->service(MemberService::class)->saveHousehold($id, $data, $this->userId());
        $this->redirect('households/show', ['id' => $id], 'Household saved.');
    }

    public function show(Request $req): string
    {
        $id = $req->int('id', true);
        $household = $this->findOr404('SELECT h.*, m.full_name AS head FROM households h LEFT JOIN members m ON m.id = h.head_member_id WHERE h.id = ?', [$id]);
        $members = $this->db->all(
            'SELECT m.id, m.full_name, m.membership_no, m.phone, m.status, hm.relationship
             FROM household_members hm JOIN members m ON m.id = hm.member_id WHERE hm.household_id = ? ORDER BY m.full_name',
            [$id]
        );
        $obligations = $this->auth->can('payments.view') ? $this->db->all(
            "SELECT c.title, o.amount_due, o.status, COALESCE(SUM(CASE WHEN p.status='confirmed' THEN p.amount END),0) paid
             FROM obligations o JOIN campaigns c ON c.id = o.campaign_id LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE o.household_id = ? GROUP BY o.id, c.title, o.amount_due, o.status, c.created_at ORDER BY c.created_at DESC",
            [$id]
        ) : [];
        $unlinked = $this->db->pairs(
            "SELECT m.id, CONCAT(m.full_name, ' (', m.membership_no, ')') FROM members m
             LEFT JOIN household_members hm ON hm.member_id = m.id
             WHERE hm.member_id IS NULL AND m.status <> 'deceased' ORDER BY m.full_name"
        );
        $memberOptions = $this->memberOptions();
        return $this->view('households/show', ['title' => $household['name']] + compact('household', 'members', 'obligations', 'unlinked', 'memberOptions'));
    }

    public function link(Request $req): never
    {
        $d = (new Validator($req))->id('household_id', 'household')->id('member_id', 'member')->required('relationship', 'Relationship', 60)->validate();
        $this->app->service(MemberService::class)->linkMember($d['household_id'], $d['member_id'], $d['relationship'], $this->userId());
        $this->redirect('households/show', ['id' => $d['household_id']], 'Member added to household.');
    }

    public function unlink(Request $req): never
    {
        $hid = $req->int('household_id');
        $this->app->service(MemberService::class)->unlinkMember($hid, $req->int('member_id'), $this->userId());
        $this->redirect('households/show', ['id' => $hid], 'Member removed from household.');
    }
}
