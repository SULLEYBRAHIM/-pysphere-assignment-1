<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Clock;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Money;
use App\Core\RuleException;

/**
 * Demonstration data. It plays five months of susu through the real services
 * with the clock set back, so every balance, receipt and expiry date is
 * produced by the same code a live system uses. All people are invented.
 */
final class DemoSeeder
{
    /** Shared by every demonstration login. Never load demo data on a live system. */
    public const PASSWORD = 'DropDemo2026';

    private const MEMBERS = [
        // name, gender, born, occupation, area, plan (1 = Standard, name, or amount), habit
        ['Ibrahim Alhassan', 'Male', '1988-03-14', 'Phone accessories trader', 'Madina Zongo, Accra', 1, 'expires_today'],
        ['Akosua Frimpong', 'Female', '1991-07-02', 'Seamstress', 'Adenta Housing Down, Accra', 1, 'advance'],
        ['Kwabena Ofori-Atta', 'Male', '1979-11-23', 'Taxi driver', 'Lapaz, Accra', 'Market Trader', 'weekly'],
        ['Hawa Mumuni', 'Female', '1985-01-30', 'Waakye seller', 'Nima, Accra', 1, 'weekly'],
        ['Selorm Agbeko', 'Male', '1994-05-18', 'Barber', 'Ashaiman, Tema', 'Student Saver', 'overdue'],
        ['Efua Baidoo', 'Female', '1982-09-09', 'Fishmonger', 'Jamestown, Accra', 'Market Trader', 'monthly'],
        ['Yaw Asante-Poku', 'Male', '1975-12-05', 'Carpenter', 'Kasoa New Market', 1, 'late'],
        ['Mariama Issahaku', 'Female', '1996-04-21', 'Hairdresser', 'Mamobi, Accra', 'Student Saver', 'weekly'],
        ['Kojo Tetteh Quarshie', 'Male', '1989-08-16', 'Welder', 'Teshie, Accra', 1, 'odd'],
        ['Abena Serwaa Boadu', 'Female', '1987-02-27', 'Provision store owner', 'Dansoman, Accra', 'Gold Drop', 'monthly'],
        ['Fuseini Yakubu', 'Male', '1992-10-11', 'Okada rider', 'Ashongman, Accra', 1, 'overdue'],
        ['Dzifa Kpodo', 'Female', '1990-06-06', 'Caterer', 'Spintex, Accra', 'Market Trader', 'advance'],
        ['Emmanuel Nii Lante', 'Male', '1983-03-03', 'Electrician', 'La, Accra', 1, 'weekly'],
        ['Adwoa Konadu', 'Female', '1998-12-19', 'Student', 'Legon, Accra', 'Student Saver', 'odd'],
        ['Alhaji Sule Garba', 'Male', '1968-05-25', 'Cattle dealer', 'Tulaku, Ashaiman', 'Gold Drop', 'monthly'],
        ['Esi Nyarko-Mensah', 'Female', '1993-09-29', 'Teacher', 'Haatso, Accra', 1, 'expires_tomorrow'],
        ['Kwesi Aidoo', 'Male', '1981-07-17', 'Mason', 'Weija, Accra', 1, 'suspended'],
        ['Rukaya Seidu', 'Female', '1986-11-08', 'Kenkey seller', 'New Town, Accra', 'Market Trader', 'weekly'],
        ['Patience Lamptey', 'Female', '1977-01-12', 'Cloth trader', 'Makola, Accra', 25, 'weekly'],
        ['Bright Owusu-Ansah', 'Male', '1995-02-08', 'Mobile Money agent', 'Circle, Accra', 1, 'expires_today'],
        ['Gifty Amponsah', 'Female', '1984-10-31', 'Nurse', 'Achimota, Accra', 'Gold Drop', 'advance'],
        ['Mohammed Awudu', 'Male', '1990-08-24', 'Butcher', 'Madina Market, Accra', 1, 'late'],
        ['Comfort Darkwah', 'Female', '1972-04-04', 'Tomato seller', 'Agbogbloshie, Accra', 'Market Trader', 'weekly'],
        ['Prince Boakye Yiadom', 'Male', '1999-06-13', 'Student', 'Kwabenya, Accra', 'Student Saver', 'new'],
    ];

    public static function run(int $adminId): void
    {
        @set_time_limit(300);
        if (Database::value('SELECT 1 FROM members LIMIT 1')) {
            throw new RuleException('Demonstration data can only be added to an empty system.');
        }
        $before = Auth::user();
        $realNow = Clock::now();
        mt_srand(20260101); // same story every time
        try {
            Database::transaction(static function () use ($adminId, $realNow) {
                self::play($adminId, $realNow);
            });
        } finally {
            Clock::freeze(null);
            Auth::become($before);
            mt_srand();
        }
    }

    private static function play(int $adminId, string $realNow): void
    {
        $today = substr($realNow, 0, 10);
        $first = Dates::add($today, -150);
        $hash = password_hash(self::PASSWORD, PASSWORD_DEFAULT);
        $admin = self::user($adminId);
        $at = static function (string $date, int $hour) use ($realNow, $today) {
            // Nothing on the last day may happen later than the real time.
            $time = sprintf('%s %02d:%02d:%02d', $date, $hour, mt_rand(0, 59), mt_rand(0, 59));
            Clock::freeze($date === $today ? min($time, $realNow) : $time);
        };

        $at($first, 8);
        Auth::become($admin);
        $staff = [];
        foreach ([['a.mensah', 'Abigail Mensah', 2], ['k.boateng', 'Kwame Boateng', 3], ['f.abdulai', 'Fatima Abdulai', 3], ['e.addo', 'Ebenezer Addo', 3]] as $i => [$username, $name, $role]) {
            $staff[] = Database::insert('users', ['role_id' => $role, 'username' => $username, 'full_name' => $name, 'email' => "$username@example.com", 'phone' => '+23320000010' . $i, 'password_hash' => $hash, 'created_by' => $adminId, 'created_at' => Clock::now()]);
        }
        $collectors = array_slice($staff, 1);
        $plans = ['Market Trader' => PlanService::create('Market Trader', 'For stall owners and drivers', 2000), 'Student Saver' => PlanService::create('Student Saver', 'Small daily amounts for students', 500), 'Gold Drop' => PlanService::create('Gold Drop', 'Higher daily savings', 5000)];

        // Registrations are spread over the first four months.
        $people = [];
        foreach (self::MEMBERS as $i => $row) {
            $joined = $row[6] === 'new' ? Dates::add($today, -2) : Dates::add($first, (int) floor($i * 4.6));
            $people[] = ['row' => $row, 'joined' => $joined, 'index' => $i, 'collector' => $collectors[$i % 3]];
        }
        usort($people, static fn ($a, $b) => strcmp($a['joined'], $b['joined']));
        foreach ($people as &$person) {
            [$name, $gender, $born, $job, $area, $plan, ] = $person['row'];
            $at($person['joined'], 9);
            Auth::become(self::user($person['collector']));
            $kin = self::MEMBERS[($person['index'] + 7) % count(self::MEMBERS)][0];
            $result = MemberService::register([
                'full_name' => $name, 'gender' => $gender, 'date_of_birth' => $born, 'phone' => sprintf('+23324%07d', 5550100 + $person['index']), 'email' => $person['index'] % 3 === 0 ? strtolower(strtok($name, ' ')) . '@example.com' : null,
                'address' => $area, 'occupation' => $job, 'next_of_kin' => strtok($kin, ' ') . ' ' . substr((string) strrchr($name, ' '), 1), 'next_of_kin_contact' => sprintf('+23320%07d', 5550200 + $person['index']), 'collector_id' => $person['collector'],
                'registration_date' => $person['joined'], 'plan_id' => is_int($plan) && $plan > 1 ? null : ($plan === 1 ? 1 : $plans[$plan]), 'daily_amount' => is_int($plan) ? $plan * 100 : 0, 'start_mode' => 'fixed', 'start_date' => $person['joined'],
            ]);
            $person['id'] = $result['id'];
            $userId = Database::insert('users', ['role_id' => 4, 'username' => $result['member_no'], 'full_name' => $name, 'phone' => null, 'password_hash' => $hash, 'created_by' => $person['collector'], 'created_at' => Clock::now()]);
            Database::update('members', ['user_id' => $userId], 'id=?', [$result['id']]);
        }
        unset($person);

        // Day by day: whoever's cover has run out pays, following their habit.
        for ($day = $first; $day <= $today; $day = Dates::add($day, 1)) {
            foreach ($people as $person) {
                if ($day < $person['joined']) {
                    continue;
                }
                $habit = $person['row'][6];
                $left = Dates::diff($day, $today); // days until the story ends
                $account = Database::one('SELECT a.*, m.status FROM member_accounts a JOIN members m ON m.id=a.member_id WHERE a.member_id=?', [$person['id']]);
                if ($account['status'] !== 'Active' || $account['next_payment_date'] > $day) {
                    continue;
                }
                $pay = self::choose($habit, $day, $left, $today, $account);
                if ($pay === null) {
                    continue;
                }
                $at($day, mt_rand(8, 16));
                Auth::become(self::user($person['collector']));
                self::pay($person['id'], $pay, $person['index']);
            }
        }
        self::finish($people, $staff, $admin, $today, $at);
    }

    /** @return ?array period for ContributionService::quote(), or null to skip this day */
    private static function choose(string $habit, string $day, int $left, string $today, array $account): ?array
    {
        $until = static fn (int $ahead) => ['type' => 'until', 'until' => Dates::add($today, $ahead)];
        switch ($habit) {
            case 'expires_today':
                return $left <= 9 ? $until(0) : ['type' => 'weeks', 'quantity' => 1];
            case 'expires_tomorrow':
                return $left <= 9 ? $until(1) : ['type' => 'days', 'quantity' => 10];
            case 'advance':
                return $left <= 12 ? $until(mt_rand(18, 45)) : ['type' => 'weeks', 'quantity' => 2];
            case 'monthly':
                return ['type' => 'months', 'quantity' => 1];
            case 'overdue':
                return $left <= 9 ? null : ['type' => 'days', 'quantity' => min($left - 8, 6)];
            case 'late': // pays days late, clearing arrears first
                return Dates::diff($account['next_payment_date'], $day) < 3 || $left <= 2 ? null : ['type' => 'days', 'quantity' => 8];
            case 'odd': // amounts that leave a part-day credit
                return ['type' => 'odd', 'quantity' => mt_rand(4, 9)];
            case 'suspended':
                return $left <= 20 ? null : ['type' => 'weeks', 'quantity' => 1];
            default:
                return ['type' => 'weeks', 'quantity' => 1];
        }
    }

    private static function pay(int $memberId, array $period, int $seed): void
    {
        $odd = $period['type'] === 'odd';
        $quote = ContributionService::quote($memberId, $odd ? ['type' => 'days', 'quantity' => $period['quantity']] : $period);
        $amount = $quote['amount'] + ($odd ? intdiv($quote['rate'], 2) : 0);
        if ($amount <= 0) {
            return;
        }
        $method = [1, 1, 2, 1, 2, 3, 1, 2][mt_rand(0, 7)];
        ContributionService::record([
            'member_id' => $memberId, 'amount' => $amount, 'method_id' => $method, 'external_reference' => $method === 1 ? '' : ($method === 2 ? 'MP' : 'BT') . str_replace('-', '', substr(Clock::today(), 2)) . mt_rand(100000, 999999),
            'period_type' => $odd ? 'amount' : $period['type'], 'period_quantity' => $period['quantity'] ?? null, 'once' => bin2hex(random_bytes(16)), 'confirm_duplicate' => true,
        ]);
    }

    /** Withdrawals, a reversal, a suspension and a pending payment, so every screen has something to show. */
    private static function finish(array $people, array $staff, array $admin, string $today, callable $at): void
    {
        $id = [];
        foreach ($people as $person) {
            $id[$person['row'][0]] = $person['id'];
        }
        $manager = self::user($staff[0]);
        foreach ([['Efua Baidoo', 60000, 25], ['Abena Serwaa Boadu', 150000, 33], ['Alhaji Sule Garba', 120000, 12], ['Hawa Mumuni', 20000, 5], ['Kwabena Ofori-Atta', 30000, 3]] as [$name, $amount, $ago]) {
            $at(Dates::add($today, -$ago), 10);
            Auth::become($manager);
            $request = WithdrawalService::request(['member_id' => $id[$name], 'type' => 'partial', 'amount' => $amount, 'method_id' => 2, 'details' => "MTN, $name", 'reason' => 'Restocking goods']);
            $at(Dates::add($today, -$ago), 14);
            Auth::become($admin);
            WithdrawalService::approve($request, '');
            if ($ago > 3) {
                WithdrawalService::complete($request, 'PO' . mt_rand(1000000, 9999999));
            }
        }
        $at($today, 9);
        Auth::become(self::user((int) Database::value('SELECT user_id FROM members WHERE id=?', [$id['Akosua Frimpong']])));
        WithdrawalService::request(['member_id' => $id['Akosua Frimpong'], 'type' => 'partial', 'amount' => 25000, 'method_id' => 2, 'details' => 'MTN 024 555 0101', 'reason' => 'School fees']);

        // A payment typed twice, then reversed.
        $at(Dates::add($today, -4), 15);
        Auth::become(self::user($staff[1]));
        $wrong = ContributionService::record(['member_id' => $id['Emmanuel Nii Lante'], 'amount' => 7000, 'method_id' => 1, 'once' => bin2hex(random_bytes(16)), 'confirm_duplicate' => true, 'notes' => 'Weekly payment']);
        $at(Dates::add($today, -4), 16);
        Auth::become($admin);
        ContributionService::reverse($wrong, 'Entered twice by mistake');

        $at(Dates::add($today, -13), 11);
        MemberService::changeStatus($id['Kwesi Aidoo'], 'Suspended', 'Travelled; asked to pause contributions');

        // Mobile Money from collectors waits for a second pair of eyes in the demo.
        \App\Core\Settings::set('approval_mode', 'non_cash');
        $at($today, 9);
        Auth::become(self::user($staff[2]));
        ContributionService::record(['member_id' => $id['Kojo Tetteh Quarshie'], 'amount' => 10000, 'method_id' => 2, 'external_reference' => 'MP' . mt_rand(100000000, 999999999), 'once' => bin2hex(random_bytes(16)), 'confirm_duplicate' => true]);

        // Yesterday's cash count for the first collector.
        $yesterday = Dates::add($today, -1);
        $expected = ReportService::expectedCash($staff[1], $yesterday);
        Database::insert('cash_reconciliations', ['user_id' => $staff[1], 'recon_date' => $yesterday, 'expected_amount' => Money::decimal($expected), 'counted_amount' => Money::decimal($expected), 'recorded_by' => $staff[0], 'created_at' => Clock::now()]);
        Database::run('UPDATE notifications SET read_at=created_at WHERE created_at<?', [Dates::add($today, -2) . ' 00:00:00']);
        ReminderService::run(true);
    }

    private static function user(int $id): array
    {
        return Database::one('SELECT u.*, r.slug AS role, m.id AS member_id FROM users u JOIN roles r ON r.id=u.role_id LEFT JOIN members m ON m.user_id=u.id WHERE u.id=?', [$id]);
    }
}
