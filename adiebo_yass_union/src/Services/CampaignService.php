<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\DomainException;
use Ayu\Core\Money;

/**
 * Contribution campaigns and the obligations they create.
 *
 * Rules (from the union's contribution policy):
 *  - project: one charge per active household (default GH₵1,000, configurable)
 *  - wedding / naming / funeral: per active eligible member (default GH₵100)
 *  - monthly: per active eligible member at the savings rate effective that month,
 *    at most one campaign per month (enforced by a unique key)
 *  - other: custom amount and basis
 */
final class CampaignService extends Service
{
    public const CATEGORIES = [
        'monthly' => 'Monthly savings',
        'project' => 'Project levy (per household)',
        'wedding' => 'Wedding contribution',
        'naming'  => 'Naming ceremony contribution',
        'funeral' => 'Funeral contribution',
        'other'   => 'Other contribution',
    ];

    private const FUND_FOR = [
        'monthly' => 'SAVINGS', 'project' => 'PROJECT',
        'wedding' => 'WELFARE', 'naming' => 'WELFARE', 'funeral' => 'WELFARE',
        'other'   => 'GENERAL',
    ];

    /** Savings rate in pesewas effective for a YYYY-MM month, or null. */
    public function savingsRateFor(string $month): ?int
    {
        $amount = $this->db->value(
            'SELECT amount FROM savings_rates WHERE effective_from <= ? ORDER BY effective_from DESC LIMIT 1',
            [$month . '-01']
        );
        return $amount === null ? null : Money::toPesewas($amount);
    }

    /**
     * @param array{title:string,category:string,period_month?:?string,due_date?:?string,
     *              welfare_event_id?:?int,notes?:?string,amount?:int,basis?:string} $data
     */
    public function create(array $data, int $userId): int
    {
        $this->actor($userId, 'campaigns.manage');
        $category = $data['category'];
        if (!isset(self::CATEGORIES[$category])) {
            throw new DomainException('Choose a valid contribution type.');
        }

        $month = null;
        $settings = $this->app->settings;
        switch ($category) {
            case 'monthly':
                $month = (string) ($data['period_month'] ?? '');
                if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
                    throw new DomainException('Select the savings month.');
                }
                $amount = $this->savingsRateFor($month);
                if ($amount === null) {
                    throw new DomainException('No monthly savings rate is in effect for ' . $month . '. The administrator must set one under Settings first.');
                }
                if ($this->db->value("SELECT id FROM campaigns WHERE period_month = ?", [$month])) {
                    throw new DomainException('A monthly savings campaign already exists for ' . $month . '.');
                }
                $basis = 'member';
                break;
            case 'project':
                $amount = Money::toPesewas($settings->get('project_household_amount'));
                $basis = 'household';
                break;
            case 'other':
                $amount = (int) ($data['amount'] ?? 0);
                $basis = ($data['basis'] ?? 'member') === 'household' ? 'household' : 'member';
                if ($amount <= 0) {
                    throw new DomainException('Enter the amount for this contribution.');
                }
                break;
            default:
                $amount = Money::toPesewas($settings->get('welfare_member_amount'));
                $basis = 'member';
        }

        return $this->db->transaction(function () use ($data, $category, $basis, $amount, $month, $userId): int {
            $fundId = (int) $this->db->value('SELECT id FROM funds WHERE code = ?', [self::FUND_FOR[$category]]);
            if (!$fundId) {
                throw new DomainException('The fund for this contribution type is missing.');
            }
            $title = trim($data['title']) !== '' ? trim($data['title'])
                : self::CATEGORIES[$category] . ($month ? ' ' . date('F Y', strtotime($month . '-01')) : '');
            $id = $this->db->insert('campaigns', [
                'fund_id'          => $fundId,
                'title'            => mb_substr($title, 0, 180),
                'category'         => $category,
                'basis'            => $basis,
                'amount'           => Money::toDecimal($amount),
                'period_month'     => $month,
                'welfare_event_id' => $data['welfare_event_id'] ?? null,
                'due_date'         => $data['due_date'] ?? null,
                'notes'            => $data['notes'] ?? null,
                'created_by'       => $userId,
            ]);
            $count = $this->generateObligations($id);
            $this->audit($userId, 'campaign.created', 'campaign', $id, [
                'category' => $category, 'basis' => $basis, 'amount' => Money::toDecimal($amount),
                'month' => $month, 'obligations' => $count,
            ]);
            return $id;
        });
    }

    /** Create obligations for every eligible payer not yet charged. Returns rows added. */
    private function generateObligations(int $campaignId): int
    {
        $c = $this->db->one('SELECT id, basis, amount FROM campaigns WHERE id = ?', [$campaignId]);
        if ($c['basis'] === 'household') {
            return $this->db->run(
                'INSERT IGNORE INTO obligations (campaign_id, household_id, amount_due)
                 SELECT ?, h.id, ? FROM households h WHERE h.active = 1',
                [$campaignId, $c['amount']]
            )->rowCount();
        }
        return $this->db->run(
            "INSERT IGNORE INTO obligations (campaign_id, member_id, amount_due)
             SELECT ?, m.id, ? FROM members m WHERE m.status = 'active' AND m.contribution_eligible = 1",
            [$campaignId, $c['amount']]
        )->rowCount();
    }

    /** Charge members or households added since the campaign was created. */
    public function syncObligations(int $campaignId, int $userId): int
    {
        $this->actor($userId, 'campaigns.manage');
        $status = $this->db->value('SELECT status FROM campaigns WHERE id = ?', [$campaignId]);
        if ($status !== 'active') {
            throw new DomainException('Only active campaigns can be updated.');
        }
        $added = $this->db->transaction(fn () => $this->generateObligations($campaignId));
        $this->audit($userId, 'campaign.synced', 'campaign', $campaignId, ['added' => $added]);
        return $added;
    }

    public function setStatus(int $campaignId, string $status, int $userId): void
    {
        $this->actor($userId, 'campaigns.manage');
        if (!in_array($status, ['active', 'closed'], true)) {
            throw new DomainException('Invalid status.');
        }
        $closed = $status === 'closed';
        $n = $this->db->update('campaigns', [
            'status'    => $status,
            'closed_by' => $closed ? $userId : null,
            'closed_at' => $closed ? date('Y-m-d H:i:s') : null,
        ], 'id = ?', [$campaignId]);
        if ($n === 0 && !$this->db->value('SELECT id FROM campaigns WHERE id = ?', [$campaignId])) {
            throw new DomainException('Campaign not found.');
        }
        $this->audit($userId, $closed ? 'campaign.closed' : 'campaign.reopened', 'campaign', $campaignId);
    }

    public function waive(int $obligationId, string $reason, int $userId): void
    {
        $this->actor($userId, 'obligations.waive');
        if (mb_strlen($reason) < 5) {
            throw new DomainException('Give a reason for the waiver.');
        }
        $this->db->transaction(function () use ($obligationId, $reason, $userId) {
            $o = $this->db->one('SELECT id, status FROM obligations WHERE id = ? FOR UPDATE', [$obligationId]);
            if (!$o || $o['status'] !== 'open') {
                throw new DomainException('Only open obligations can be waived.');
            }
            $paid = (int) $this->db->value(
                "SELECT COUNT(*) FROM payments WHERE obligation_id = ? AND status IN ('pending','confirmed')",
                [$obligationId]
            );
            if ($paid > 0) {
                throw new DomainException('This obligation has payments recorded against it and cannot be waived.');
            }
            $this->db->update('obligations', [
                'status' => 'waived', 'waived_reason' => mb_substr($reason, 0, 255),
                'waived_by' => $userId, 'waived_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$obligationId]);
        });
        $this->audit($userId, 'obligation.waived', 'obligation', $obligationId, ['reason' => $reason]);
    }

    /** Amounts (pesewas) due, confirmed, pending and outstanding for an obligation. */
    public function position(int $obligationId): array
    {
        $row = $this->db->one(
            "SELECT o.amount_due, o.status,
                COALESCE(SUM(CASE WHEN p.status = 'confirmed' THEN p.amount END), 0) AS confirmed,
                COALESCE(SUM(CASE WHEN p.status = 'pending' THEN p.amount END), 0) AS pending
             FROM obligations o LEFT JOIN payments p ON p.obligation_id = o.id
             WHERE o.id = ? GROUP BY o.id, o.amount_due, o.status",
            [$obligationId]
        );
        if (!$row) {
            throw new DomainException('Obligation not found.');
        }
        $due = Money::toPesewas($row['amount_due']);
        $confirmed = Money::toPesewas($row['confirmed']);
        $pending = Money::toPesewas($row['pending']);
        return [
            'due' => $due, 'confirmed' => $confirmed, 'pending' => $pending,
            'outstanding' => max(0, $due - $confirmed - $pending), 'status' => $row['status'],
        ];
    }
}
