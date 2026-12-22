<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Money;
use App\Core\RuleException;

/**
 * Contribution plans and daily amounts. A change always starts today or later;
 * earlier days keep the rate they had, and days already paid keep their price.
 */
final class PlanService
{
    /** Current amount of every plan, with member counts. */
    public static function all(bool $activeOnly = false): array
    {
        return Database::all("SELECT p.*,
                (SELECT r.daily_amount FROM contribution_rates r WHERE r.plan_id=p.id AND r.superseded_at IS NULL AND r.effective_from<=? ORDER BY r.effective_from DESC, r.id DESC LIMIT 1) AS daily_amount,
                (SELECT COUNT(*) FROM members m WHERE m.status='Active' AND p.id=(SELECT h.plan_id FROM member_plan_history h WHERE h.member_id=m.id AND h.superseded_at IS NULL AND h.effective_from<=? ORDER BY h.effective_from DESC, h.id DESC LIMIT 1)) AS members
            FROM contribution_plans p " . ($activeOnly ? "WHERE p.status='active' " : '') . 'ORDER BY p.is_default DESC, p.status, p.name', [Clock::today(), Clock::today()]);
    }

    public static function defaultPlan(): array
    {
        foreach (self::all(true) as $plan) {
            if ($plan['is_default']) {
                return $plan;
            }
        }
        throw new RuleException('There is no default contribution plan. Set one on the Plans page.');
    }

    public static function create(string $name, string $description, int $amount): int
    {
        return Database::transaction(static function () use ($name, $description, $amount): int {
            if (Database::value('SELECT 1 FROM contribution_plans WHERE name=?', [$name])) {
                throw new RuleException('A plan with this name already exists.', ['name' => 'Already in use.']);
            }
            $now = Clock::now();
            $id = Database::insert('contribution_plans', ['name' => $name, 'description' => $description, 'created_by' => Auth::id(), 'created_at' => $now]);
            Database::insert('contribution_rates', ['plan_id' => $id, 'daily_amount' => Money::decimal($amount), 'effective_from' => '2000-01-01', 'created_by' => Auth::id(), 'created_at' => $now]);
            Audit::log('plan.created', "Created plan $name at " . Money::format($amount) . ' a day', 'plan', $id);
            return $id;
        });
    }

    public static function update(int $id, string $name, string $description): void
    {
        $plan = self::find($id);
        if (Database::value('SELECT 1 FROM contribution_plans WHERE name=? AND id<>?', [$name, $id])) {
            throw new RuleException('A plan with this name already exists.', ['name' => 'Already in use.']);
        }
        [$old, $new] = Audit::diff($plan, ['name' => $name, 'description' => $description]);
        Database::update('contribution_plans', ['name' => $name, 'description' => $description, 'updated_at' => Clock::now()], 'id=?', [$id]);
        Audit::log('plan.updated', "Updated plan $name", 'plan', $id, $old, $new);
    }

    public static function find(int $id): array
    {
        $plan = Database::one('SELECT * FROM contribution_plans WHERE id=?', [$id]);
        if (!$plan) {
            throw new RuleException('Plan not found.');
        }
        return $plan;
    }

    public static function rates(int $id): array
    {
        return Database::all('SELECT r.*, u.full_name AS staff FROM contribution_rates r LEFT JOIN users u ON u.id=r.created_by WHERE r.plan_id=? ORDER BY r.effective_from DESC, r.id DESC', [$id]);
    }

    public static function setDefault(int $id): void
    {
        Database::transaction(static function () use ($id) {
            $plan = self::find($id);
            if ($plan['status'] !== 'active') {
                throw new RuleException('Restore this plan before making it the default.');
            }
            Database::run('UPDATE contribution_plans SET is_default=(id=?)', [$id]);
            Audit::log('plan.default', "Made {$plan['name']} the default plan", 'plan', $id);
        });
    }

    public static function setStatus(int $id, string $status): void
    {
        $plan = self::find($id);
        if ($status === 'archived' && $plan['is_default']) {
            throw new RuleException('Choose another default plan before archiving this one.');
        }
        Database::update('contribution_plans', ['status' => $status, 'updated_at' => Clock::now()], 'id=?', [$id]);
        Audit::log('plan.' . $status, ucfirst($status === 'active' ? 'restored' : 'archived') . " plan {$plan['name']}", 'plan', $id);
    }

    /** New daily amount for a plan and everyone on it, from $from onwards. Returns members affected. */
    public static function changeRate(int $planId, int $amount, string $from): int
    {
        self::notPast($from);
        return Database::transaction(static function () use ($planId, $amount, $from): int {
            $plan = self::find($planId);
            $now = Clock::now();
            $old = Database::value('SELECT daily_amount FROM contribution_rates WHERE plan_id=? AND superseded_at IS NULL AND effective_from<=? ORDER BY effective_from DESC, id DESC LIMIT 1', [$planId, $from]);
            Database::run('UPDATE contribution_rates SET superseded_at=? WHERE plan_id=? AND superseded_at IS NULL AND effective_from>=?', [$now, $planId, $from]);
            Database::insert('contribution_rates', ['plan_id' => $planId, 'daily_amount' => Money::decimal($amount), 'effective_from' => $from, 'created_by' => Auth::id(), 'created_at' => $now]);
            // Everyone whose assignment on that date is this plan moves to the new amount.
            $members = Database::column("SELECT m.id FROM members m WHERE m.status<>'Archived' AND ?=(SELECT h.plan_id FROM member_plan_history h WHERE h.member_id=m.id AND h.superseded_at IS NULL AND h.effective_from<=? ORDER BY h.effective_from DESC, h.id DESC LIMIT 1)", [$planId, $from]);
            foreach ($members as $id) {
                Database::run('UPDATE member_plan_history SET superseded_at=? WHERE member_id=? AND plan_id=? AND superseded_at IS NULL AND effective_from>=?', [$now, $id, $planId, $from]);
                Database::insert('member_plan_history', ['member_id' => $id, 'plan_id' => $planId, 'daily_amount' => Money::decimal($amount), 'effective_from' => $from, 'reason' => 'Plan amount changed', 'changed_by' => Auth::id(), 'created_at' => $now]);
            }
            Audit::log('plan.rate_changed', "Changed {$plan['name']} to " . Money::format($amount) . ' a day from ' . fdate($from) . ' for ' . plural(count($members), 'member'), 'plan', $planId, ['daily_amount' => $old], ['daily_amount' => Money::decimal($amount), 'effective_from' => $from]);
            return count($members);
        });
    }

    /** Moves one member to a plan, or to an individual amount when $planId is null. */
    public static function assign(int $memberId, ?int $planId, int $amount, string $from, string $reason, bool $initial = false): void
    {
        if (!$initial) {
            self::notPast($from);
        }
        Database::transaction(static function () use ($memberId, $planId, $amount, $from, $reason, $initial) {
            $now = Clock::now();
            if ($planId !== null) {
                $plan = self::find($planId);
                if ($plan['status'] !== 'active') {
                    throw new RuleException('This plan is archived.', ['plan_id' => 'Choose an active plan.']);
                }
            }
            Database::run('UPDATE member_plan_history SET superseded_at=? WHERE member_id=? AND superseded_at IS NULL AND effective_from>=?', [$now, $memberId, $from]);
            // A plan may already have later amounts scheduled; copy those too.
            $steps = $planId === null ? [['from' => $from, 'amount' => Money::decimal($amount)]] : self::steps($planId, $from);
            foreach ($steps as $step) {
                Database::insert('member_plan_history', ['member_id' => $memberId, 'plan_id' => $planId, 'daily_amount' => $step['amount'], 'effective_from' => $step['from'], 'reason' => $reason, 'changed_by' => Auth::id(), 'created_at' => $now]);
            }
            if (!$initial) {
                $member = Database::one('SELECT full_name, member_no FROM members WHERE id=?', [$memberId]);
                Audit::log('member.plan_changed', "Changed {$member['full_name']} ({$member['member_no']}) to " . money($steps[0]['amount']) . ' a day from ' . fdate($from), 'member', $memberId, null, ['plan_id' => $planId, 'steps' => $steps]);
            }
        });
    }

    private static function steps(int $planId, string $from): array
    {
        $steps = [];
        foreach (Database::all('SELECT daily_amount, effective_from FROM contribution_rates WHERE plan_id=? AND superseded_at IS NULL ORDER BY effective_from, id', [$planId]) as $rate) {
            if ($rate['effective_from'] <= $from) {
                $steps[0] = ['from' => $from, 'amount' => $rate['daily_amount']];
            } else {
                $steps[] = ['from' => $rate['effective_from'], 'amount' => $rate['daily_amount']];
            }
        }
        return $steps;
    }

    private static function notPast(string $from): void
    {
        if ($from < Clock::today()) {
            throw new RuleException('A new daily amount can only start today or later, so past days keep their rate.', ['effective_from' => 'Choose today or a later date.']);
        }
    }

    /** What the member pays today, plus the next scheduled change if there is one. */
    public static function current(int $memberId): array
    {
        $today = Clock::today();
        $sql = 'SELECT h.*, p.name AS plan_name FROM member_plan_history h LEFT JOIN contribution_plans p ON p.id=h.plan_id WHERE h.member_id=? AND h.superseded_at IS NULL';
        return [
            'now'  => Database::one("$sql AND h.effective_from<=? ORDER BY h.effective_from DESC, h.id DESC LIMIT 1", [$memberId, $today]) ?? Database::one("$sql ORDER BY h.effective_from, h.id LIMIT 1", [$memberId]),
            'next' => Database::one("$sql AND h.effective_from>? ORDER BY h.effective_from, h.id LIMIT 1", [$memberId, $today]),
        ];
    }

    /** Working days and holiday counting, from $from onwards. */
    public static function changePolicy(array $days, bool $countHolidays, string $from): void
    {
        sort($days);
        if (!$days || array_diff($days, [1, 2, 3, 4, 5, 6, 7])) {
            throw new RuleException('Choose at least one contribution day.', ['days' => 'Choose at least one day.']);
        }
        self::notPast($from);
        Database::transaction(static function () use ($days, $countHolidays, $from) {
            Database::run('DELETE FROM contribution_policies WHERE effective_from>=?', [$from]);
            Database::insert('contribution_policies', ['effective_from' => $from, 'working_days' => implode(',', $days), 'count_holidays' => (int) $countHolidays, 'created_by' => Auth::id(), 'created_at' => Clock::now()]);
            MemberLedger::refreshAll();
            Audit::log('policy.changed', 'Changed contribution days from ' . fdate($from), 'policy', null, null, ['days' => implode(',', $days), 'count_holidays' => $countHolidays]);
        });
    }

    public static function addHoliday(string $date, string $name): void
    {
        if ($date < Clock::today()) {
            throw new RuleException('Holidays can only be added for today or later.', ['holiday_date' => 'Choose today or a later date.']);
        }
        Database::transaction(static function () use ($date, $name) {
            if (Database::value('SELECT 1 FROM public_holidays WHERE holiday_date=?', [$date])) {
                throw new RuleException('There is already a holiday on ' . fdate($date) . '.', ['holiday_date' => 'Already on the list.']);
            }
            $id = Database::insert('public_holidays', ['holiday_date' => $date, 'name' => $name]);
            MemberLedger::refreshAll();
            Audit::log('holiday.added', "Added holiday $name on " . fdate($date), 'holiday', $id);
        });
    }

    public static function removeHoliday(int $id): void
    {
        Database::transaction(static function () use ($id) {
            $holiday = Database::one('SELECT * FROM public_holidays WHERE id=?', [$id]);
            if (!$holiday || $holiday['holiday_date'] < Clock::today()) {
                throw new RuleException('Past holidays stay on record.');
            }
            Database::run('DELETE FROM public_holidays WHERE id=?', [$id]);
            MemberLedger::refreshAll();
            Audit::log('holiday.removed', "Removed holiday {$holiday['name']} on " . fdate($holiday['holiday_date']), 'holiday', $id);
        });
    }
}
