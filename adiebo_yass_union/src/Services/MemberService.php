<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;

final class MemberService extends Service
{
    public const FIELDS = ['membership_no', 'full_name', 'gender', 'date_of_birth', 'phone', 'email', 'address',
        'occupation', 'family_branch', 'joined_on', 'status', 'contribution_eligible', 'notes'];

    public function nextMembershipNo(): string
    {
        $prefix = $this->app->settings->get('membership_prefix') ?: 'AYU-M';
        $max = (int) $this->db->value(
            'SELECT MAX(CAST(SUBSTRING(membership_no, ?) AS UNSIGNED)) FROM members WHERE membership_no LIKE ?',
            [strlen($prefix) + 2, $prefix . '-%']
        );
        return sprintf('%s-%04d', $prefix, $max + 1);
    }

    public function save(?int $id, array $d, int $userId): int
    {
        $this->actor($userId, 'members.manage');
        $data = array_intersect_key($d, array_flip(self::FIELDS));
        if (empty($data['membership_no'])) {
            $data['membership_no'] = $this->nextMembershipNo();
        }
        if (!empty($data['date_of_birth']) && $data['date_of_birth'] > date('Y-m-d')) {
            throw new DomainException('Date of birth cannot be in the future.');
        }
        if ($id === null) {
            $id = $this->db->insert('members', $data);
            $this->audit($userId, 'member.created', 'member', $id, ['membership_no' => $data['membership_no']]);
        } else {
            $before = $this->db->one('SELECT status, contribution_eligible FROM members WHERE id = ?', [$id]);
            if (!$before) {
                throw new DomainException('Member not found.');
            }
            $this->db->update('members', $data, 'id = ?', [$id]);
            $this->audit($userId, 'member.updated', 'member', $id, [
                'status' => [$before['status'], $data['status'] ?? null],
                'eligible' => [(int) $before['contribution_eligible'], $data['contribution_eligible'] ?? null],
            ]);
        }
        return $id;
    }

    public function saveHousehold(?int $id, array $d, int $userId): int
    {
        $this->actor($userId, 'households.manage');
        $data = [
            'name' => $d['name'], 'branch' => $d['branch'] ?? null, 'head_member_id' => $d['head_member_id'] ?? null,
            'phone' => $d['phone'] ?? null, 'notes' => $d['notes'] ?? null, 'active' => $d['active'] ?? 1,
        ];
        return $this->db->transaction(function () use ($id, $data, $userId): int {
            if ($id === null) {
                $id = $this->db->insert('households', $data);
                $this->audit($userId, 'household.created', 'household', $id);
            } else {
                $this->db->update('households', $data, 'id = ?', [$id]);
                $this->audit($userId, 'household.updated', 'household', $id);
            }
            if ($data['head_member_id']) {
                $this->linkMember($id, (int) $data['head_member_id'], 'Head of household', $userId, true);
            }
            return $id;
        });
    }

    public function linkMember(int $householdId, int $memberId, string $relationship, int $userId, bool $allowMove = false): void
    {
        $this->actor($userId, 'households.manage');
        $current = $this->db->value('SELECT household_id FROM household_members WHERE member_id = ?', [$memberId]);
        if ($current && (int) $current !== $householdId && !$allowMove) {
            $name = $this->db->value('SELECT name FROM households WHERE id = ?', [$current]);
            throw new DomainException("This member already belongs to the household \"$name\". Remove them there first.");
        }
        $this->db->transaction(function () use ($householdId, $memberId, $relationship) {
            $this->db->run('DELETE FROM household_members WHERE member_id = ?', [$memberId]);
            $this->db->insert('household_members', [
                'household_id' => $householdId, 'member_id' => $memberId, 'relationship' => $relationship,
            ]);
        });
        $this->audit($userId, 'household.member_linked', 'household', $householdId, ['member_id' => $memberId]);
    }

    public function unlinkMember(int $householdId, int $memberId, int $userId): void
    {
        $this->actor($userId, 'households.manage');
        if ((int) $this->db->value('SELECT head_member_id FROM households WHERE id = ?', [$householdId]) === $memberId) {
            throw new DomainException('Choose a different head of household before removing this member.');
        }
        $this->db->run('DELETE FROM household_members WHERE household_id = ? AND member_id = ?', [$householdId, $memberId]);
        $this->audit($userId, 'household.member_unlinked', 'household', $householdId, ['member_id' => $memberId]);
    }

    /** Statement of all obligations and payments for a member (and their household). */
    public function statement(int $memberId): array
    {
        $householdId = $this->db->value('SELECT household_id FROM household_members WHERE member_id = ?', [$memberId]);
        $rows = $this->db->all(
            "SELECT o.id, c.title, c.category, c.due_date, o.amount_due, o.status, o.household_id,
                COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) AS paid,
                COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount END), 0) AS pending
             FROM obligations o
             JOIN campaigns c ON c.id = o.campaign_id
             LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE o.member_id = ? OR (o.household_id IS NOT NULL AND o.household_id = ?)
             GROUP BY o.id, c.title, c.category, c.due_date, o.amount_due, o.status, o.household_id, c.created_at
             ORDER BY c.created_at DESC",
            [$memberId, $householdId ?: 0]
        );
        $payments = $this->db->all(
            "SELECT p.id, p.receipt_no, p.reference_no, p.amount, p.method, p.status, p.paid_on, c.title
             FROM payments p JOIN obligations o ON o.id = p.obligation_id JOIN campaigns c ON c.id = o.campaign_id
             WHERE o.member_id = ? OR (o.household_id IS NOT NULL AND o.household_id = ?)
             ORDER BY p.paid_on DESC, p.id DESC",
            [$memberId, $householdId ?: 0]
        );
        return ['obligations' => $rows, 'payments' => $payments, 'household_id' => $householdId];
    }
}
