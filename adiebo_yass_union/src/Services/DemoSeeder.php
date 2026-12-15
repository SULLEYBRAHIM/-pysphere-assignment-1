<?php
declare(strict_types=1);

namespace Ayu\Services;

use Ayu\Core\Auth;
use Ayu\Core\DomainException;
use Ayu\Core\Money;

/** Demonstration data for training and testing. Never run on a live database. */
final class DemoSeeder extends Service
{
    /** @return array<string,string> username => password */
    public function run(): array
    {
        if ((int) $this->db->value('SELECT COUNT(*) FROM members') > 0) {
            throw new DomainException('Demo data can only be loaded into an empty database.');
        }
        $accounts = [];
        $ids = [];
        foreach (['admin' => 'Demo Administrator', 'president' => 'Kwame Asante', 'secretary' => 'Abena Owusu',
                  'treasurer' => 'Yaw Mensah', 'pro' => 'Efua Boateng', 'auditor' => 'Kofi Darko'] as $role => $name) {
            $existing = $this->db->value('SELECT id FROM users WHERE username = ?', [$role]);
            if ($existing) {
                $ids[$role] = (int) $existing;
                $accounts[$role] = '(existing account, password unchanged)';
                continue;
            }
            $password = Auth::temporaryPassword();
            $ids[$role] = $this->db->insert('users', [
                'username' => $role, 'full_name' => $name, 'role' => $role,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT), 'must_change_password' => 0,
            ]);
            $accounts[$role] = $password;
        }

        $members = new MemberService($this->app);
        $names = ['Ama Serwaa', 'Kojo Antwi', 'Akosua Agyeman', 'Kwabena Osei', 'Adwoa Nkansah', 'Yaa Asantewaa',
            'Fiifi Quansah', 'Esi Mensah', 'Nana Kyei', 'Afua Sarpong', 'Kwesi Arthur', 'Abla Dzifa',
            'Mawuli Agbeko', 'Selorm Kpodo', 'Akua Donkor', 'Paa Kwesi Annan'];
        $branches = ['Adiebo Central', 'Yass North', 'Odumase', 'Asafo Line'];
        $memberIds = [];
        foreach ($names as $i => $n) {
            $memberIds[] = $members->save(null, [
                'full_name' => $n, 'gender' => $i % 2 ? 'male' : 'female',
                'phone' => sprintf('024%07d', 1000000 + $i * 7919), 'family_branch' => $branches[$i % 4],
                'joined_on' => date('Y-m-d', strtotime('-' . (30 + $i * 20) . ' days')),
                'status' => 'active', 'contribution_eligible' => 1,
            ], $ids['secretary']);
        }
        foreach (array_chunk($memberIds, 4) as $i => $chunk) {
            $hid = $members->saveHousehold(null, [
                'name' => explode(' ', $names[$i * 4])[1] . ' Household', 'branch' => $branches[$i],
                'head_member_id' => $chunk[0],
            ], $ids['secretary']);
            foreach (array_slice($chunk, 1) as $j => $mid) {
                $members->linkMember($hid, $mid, $j === 0 ? 'Spouse' : 'Child', $ids['secretary']);
            }
        }

        $this->db->insert('savings_rates', [
            'amount' => '50.00', 'effective_from' => date('Y-m-01', strtotime('-3 months')), 'created_by' => $ids['admin'],
        ]);

        $campaigns = new CampaignService($this->app);
        $payments = new PaymentService($this->app);
        $created = [];
        for ($m = 2; $m >= 0; $m--) {
            $created[] = $campaigns->create(['title' => '', 'category' => 'monthly',
                'period_month' => date('Y-m', strtotime("first day of -$m months")),
                'due_date' => date('Y-m-28', strtotime("first day of -$m months"))], $ids['treasurer']);
        }
        $created[] = $campaigns->create(['title' => 'Community hall roofing', 'category' => 'project',
            'due_date' => date('Y-m-d', strtotime('+60 days'))], $ids['president']);
        $wid = $this->db->insert('welfare_events', ['event_type' => 'funeral', 'title' => 'Funeral of the late Opanin Mensah',
            'event_date' => date('Y-m-d', strtotime('-10 days')), 'beneficiary_member_id' => $memberIds[7], 'created_by' => $ids['secretary']]);
        $created[] = $campaigns->create(['title' => 'Funeral support: Mensah family', 'category' => 'funeral',
            'welfare_event_id' => $wid], $ids['treasurer']);

        $ref = 1000;
        foreach ($created as $k => $cid) {
            $obs = $this->db->all('SELECT id, amount_due FROM obligations WHERE campaign_id = ? ORDER BY id', [$cid]);
            foreach ($obs as $i => $o) {
                if (($i + $k) % 4 === 3) {
                    continue; // leave some in arrears
                }
                $amount = Money::toPesewas($o['amount_due']);
                if ($k === 3) {
                    $amount = intdiv($amount, 2);
                }
                $method = ['cash', 'momo', 'bank'][$i % 3];
                $pid = $payments->record(['obligation_id' => (int) $o['id'], 'amount' => $amount, 'method' => $method,
                    'reference_no' => 'DEMO-' . $ref++, 'paid_on' => date('Y-m-d', strtotime('-' . (($i * 3) % 40) . ' days'))], $ids['treasurer']);
                if ($i % 5 !== 4) {
                    $payments->confirm($pid, $ids['president']);
                }
            }
        }

        $expenses = new ExpenseService($this->app);
        $e1 = $expenses->request(['fund_id' => (int) $this->db->value("SELECT id FROM funds WHERE code='WELFARE'"),
            'payee' => 'Mensah family', 'description' => 'Union funeral donation', 'amount' => 80000, 'welfare_event_id' => $wid], $ids['secretary']);
        $expenses->decide($e1, 'approved', 'Per welfare policy', $ids['president']);
        $expenses->pay($e1, ['method' => 'cash', 'reference' => 'PV-0001', 'paid_on' => date('Y-m-d', strtotime('-5 days'))], $ids['treasurer']);
        $expenses->request(['fund_id' => (int) $this->db->value("SELECT id FROM funds WHERE code='PROJECT'"),
            'payee' => 'Asafo Roofing Works', 'description' => 'Deposit for roofing sheets', 'amount' => 150000], $ids['treasurer']);

        $mid = $this->db->insert('meetings', ['title' => 'Quarterly general meeting', 'meeting_type' => 'general',
            'meeting_at' => date('Y-m-d 16:00:00', strtotime('-14 days')), 'venue' => 'Community centre',
            'agenda' => "1. Opening prayer\n2. Financial report\n3. Roofing project\n4. AOB",
            'minutes' => 'Members approved the roofing levy. Treasurer presented the savings position.', 'status' => 'held', 'created_by' => $ids['secretary']]);
        foreach ($memberIds as $i => $member) {
            $this->db->insert('attendance', ['meeting_id' => $mid, 'member_id' => $member,
                'status' => ['present', 'present', 'present', 'absent', 'excused'][$i % 5], 'recorded_by' => $ids['secretary']]);
        }
        $this->db->insert('meetings', ['title' => 'Executive planning session', 'meeting_type' => 'executive',
            'meeting_at' => date('Y-m-d 18:30:00', strtotime('+6 days')), 'venue' => 'Secretariat', 'created_by' => $ids['secretary']]);
        $this->db->insert('announcements', ['title' => 'Roofing levy approved', 'body' => 'Each household contributes GH₵1,000 towards the community hall roof. Pay to the treasurer or by mobile money.',
            'pinned' => 1, 'created_by' => $ids['pro']]);
        $this->db->insert('assets', ['asset_tag' => 'AYU-A-001', 'name' => 'Canopy (20 seats)', 'location' => 'Secretariat store',
            'custodian' => 'Secretary', 'cost' => '2500.00', 'acquired_on' => date('Y-m-d', strtotime('-200 days')), 'created_by' => $ids['secretary']]);
        $ba = (new BankingService($this->app))->addAccount(['label' => 'Union current account', 'institution' => 'GCB Bank',
            'account_last4' => '4821', 'ledger_account_code' => '1200', 'opening_balance' => 0], $ids['treasurer']);
        $this->app->audit->log($ids['admin'], 'demo.seeded', 'system', 0);
        return $accounts;
    }
}
