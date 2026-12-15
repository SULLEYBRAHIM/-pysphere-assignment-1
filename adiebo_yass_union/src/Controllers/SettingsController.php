<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\DomainException;
use Ayu\Core\Money;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class SettingsController extends Controller
{
    public function index(Request $req): string
    {
        $rates = $this->db->all('SELECT r.*, u.full_name FROM savings_rates r JOIN users u ON u.id = r.created_by ORDER BY r.effective_from DESC');
        $funds = $this->db->all('SELECT f.*, a.name credit_name, x.name expense_name FROM funds f JOIN accounts a ON a.code = f.credit_account_code JOIN accounts x ON x.code = f.expense_account_code ORDER BY f.id');
        return $this->view('settings/index', ['title' => 'Settings', 's' => $this->app->settings] + compact('rates', 'funds'));
    }

    public function update(Request $req): never
    {
        $d = (new Validator($req))
            ->required('org_name', 'Organisation name', 120)
            ->optional('org_motto', 'Motto', 120)
            ->optional('org_address', 'Address')
            ->phone('org_phone', 'Phone')
            ->email('org_email', 'Email')
            ->pattern('receipt_prefix', 'Receipt prefix', '/^[A-Z0-9]{2,10}$/', 'must be 2-10 capital letters or digits.')
            ->pattern('membership_prefix', 'Membership number prefix', '/^[A-Z0-9-]{2,12}$/', 'must be 2-12 capital letters, digits or dashes.')
            ->money('project_household_amount', 'Project levy')
            ->money('welfare_member_amount', 'Welfare contribution')
            ->in('expense_approvals_required', 'number of approvals', ['1', '2', '3'])
            ->validate();
        $changed = [];
        foreach ($d as $k => $v) {
            $value = in_array($k, ['project_household_amount', 'welfare_member_amount'], true) ? Money::toDecimal($v) : (string) ($v ?? '');
            if ($this->app->settings->get($k) !== $value) {
                $changed[$k] = [$this->app->settings->get($k), $value];
                $this->app->settings->set($k, $value, $this->userId());
            }
        }
        $this->audit('settings.updated', 'settings', null, $changed);
        $this->redirect('settings', [], $changed ? 'Settings saved. New amounts apply to campaigns created from now on.' : 'No changes.', $changed ? 'success' : 'info');
    }

    public function storeRate(Request $req): never
    {
        $d = (new Validator($req))->money('amount', 'Monthly amount')->month('effective_month', 'Effective month')->optional('notes', 'Notes')->validate();
        $from = $d['effective_month'] . '-01';
        if ($this->db->value('SELECT id FROM campaigns WHERE category = ? AND period_month >= ?', ['monthly', $d['effective_month']])) {
            throw new DomainException('Monthly campaigns already exist from ' . $d['effective_month'] . ' onward. Choose a later month so existing obligations keep their rate.');
        }
        if ($this->db->value('SELECT id FROM savings_rates WHERE effective_from = ?', [$from])) {
            throw new DomainException('A rate already starts in that month.');
        }
        $id = $this->db->insert('savings_rates', ['amount' => Money::toDecimal($d['amount']), 'effective_from' => $from, 'notes' => $d['notes'], 'created_by' => $this->userId()]);
        $this->audit('savings_rate.created', 'savings_rate', $id, ['amount' => Money::toDecimal($d['amount']), 'from' => $from]);
        $this->redirect('settings', [], 'Savings rate saved.');
    }
}
