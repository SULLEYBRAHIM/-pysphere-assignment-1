<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;
use Ayu\Services\MemberService;

final class MemberController extends Controller
{
    private function filters(Request $req): array
    {
        $where = ['1 = 1'];
        $params = [];
        if (($q = $req->query('q')) !== '') {
            $where[] = '(m.full_name LIKE ? OR m.membership_no LIKE ? OR m.phone LIKE ?)';
            array_push($params, "%$q%", "%$q%", "%$q%");
        }
        $status = $req->query('status', 'active');
        if (in_array($status, ['active', 'inactive', 'deceased'], true)) {
            $where[] = 'm.status = ?';
            $params[] = $status;
        }
        if (($branch = $req->query('branch')) !== '') {
            $where[] = 'm.family_branch = ?';
            $params[] = $branch;
        }
        return [implode(' AND ', $where), $params];
    }

    public function index(Request $req): string
    {
        [$where, $params] = $this->filters($req);
        $pager = $this->paginate("SELECT COUNT(*) FROM members m WHERE $where", $params, $req);
        $members = $this->db->all(
            "SELECT m.*, h.name AS household
             FROM members m
             LEFT JOIN household_members hm ON hm.member_id = m.id
             LEFT JOIN households h ON h.id = hm.household_id
             WHERE $where ORDER BY m.full_name" . $pager->sql(),
            $params
        );
        $branches = array_column($this->db->all("SELECT DISTINCT family_branch FROM members WHERE family_branch IS NOT NULL AND family_branch <> '' ORDER BY family_branch"), 'family_branch');
        return $this->view('members/index', ['title' => 'Members'] + compact('members', 'pager', 'branches'));
    }

    public function export(Request $req): never
    {
        [$where, $params] = $this->filters($req);
        $rows = $this->db->all(
            "SELECT m.membership_no, m.full_name, m.gender, m.phone, m.email, m.family_branch, h.name, m.joined_on, m.status,
                    IF(m.contribution_eligible, 'yes', 'no')
             FROM members m LEFT JOIN household_members hm ON hm.member_id = m.id LEFT JOIN households h ON h.id = hm.household_id
             WHERE $where ORDER BY m.full_name",
            $params
        );
        $this->audit('members.exported', null, null, ['rows' => count($rows)]);
        $this->csv('members-' . date('Ymd') . '.csv', ['Membership no', 'Full name', 'Gender', 'Phone', 'Email', 'Branch', 'Household', 'Joined', 'Status', 'Eligible'], $rows);
    }

    public function create(Request $req): string
    {
        $member = ['membership_no' => $this->app->service(MemberService::class)->nextMembershipNo(), 'joined_on' => date('Y-m-d'), 'status' => 'active', 'contribution_eligible' => 1];
        return $this->view('members/form', ['title' => 'Register member', 'member' => $member, 'isNew' => true]);
    }

    public function edit(Request $req): string
    {
        $member = $this->findOr404('SELECT * FROM members WHERE id = ?', [$req->int('id', true)]);
        return $this->view('members/form', ['title' => 'Edit ' . $member['full_name'], 'member' => $member, 'isNew' => false]);
    }

    private function validated(Request $req): array
    {
        return (new Validator($req))
            ->optional('membership_no', 'Membership number', 40)
            ->required('full_name', 'Full name', 150)
            ->in('gender', 'gender', ['', 'female', 'male'])
            ->date('date_of_birth', 'Date of birth', false)
            ->phone('phone', 'Phone')
            ->email('email', 'Email')
            ->optional('address', 'Address')
            ->optional('occupation', 'Occupation', 120)
            ->optional('family_branch', 'Family branch', 120)
            ->date('joined_on', 'Date joined')
            ->in('status', 'status', ['active', 'inactive', 'deceased'])
            ->bool('contribution_eligible')
            ->text('notes', 'Notes')
            ->validate();
    }

    public function store(Request $req): never
    {
        $data = $this->validated($req);
        $data['gender'] = $data['gender'] ?: null;
        $id = $this->app->service(MemberService::class)->save(null, $data, $this->userId());
        $this->redirect('members/show', ['id' => $id], 'Member registered.');
    }

    public function update(Request $req): never
    {
        $id = $req->int('id');
        $data = $this->validated($req);
        $data['gender'] = $data['gender'] ?: null;
        if (empty($data['membership_no'])) {
            unset($data['membership_no']);
        }
        $this->app->service(MemberService::class)->save($id, $data, $this->userId());
        $this->redirect('members/show', ['id' => $id], 'Member details saved.');
    }

    public function show(Request $req): string
    {
        $id = $req->int('id', true);
        $member = $this->findOr404(
            'SELECT m.*, h.id AS household_id, h.name AS household, hm.relationship
             FROM members m LEFT JOIN household_members hm ON hm.member_id = m.id LEFT JOIN households h ON h.id = hm.household_id
             WHERE m.id = ?',
            [$id]
        );
        $statement = $this->auth->can('payments.view') ? $this->app->service(MemberService::class)->statement($id) : null;
        $attendance = $this->db->one(
            "SELECT COUNT(*) total, SUM(status = 'present') present FROM attendance WHERE member_id = ?",
            [$id]
        );
        $account = $this->db->one('SELECT username, active FROM users WHERE member_id = ?', [$id]);
        $offices = $this->db->all('SELECT office, starts_on, ends_on FROM office_terms WHERE member_id = ? ORDER BY starts_on DESC', [$id]);
        return $this->view('members/show', ['title' => $member['full_name']] + compact('member', 'statement', 'attendance', 'account', 'offices'));
    }
}
