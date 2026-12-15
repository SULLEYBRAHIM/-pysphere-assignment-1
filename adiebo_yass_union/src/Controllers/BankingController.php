<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\DomainException;
use Ayu\Core\Request;
use Ayu\Core\Session;
use Ayu\Core\Validator;
use Ayu\Services\BankingService;

final class BankingController extends Controller
{
    public function index(Request $req): string
    {
        $service = $this->app->service(BankingService::class);
        $accounts = array_map(fn ($a) => $service->reconciliation((int) $a['id']), $this->db->all('SELECT id FROM bank_accounts ORDER BY active DESC, label'));
        return $this->view('banking/index', ['title' => 'Banking'] + compact('accounts'));
    }

    public function account(Request $req): string
    {
        $id = $req->int('id', true);
        $this->findOr404('SELECT id FROM bank_accounts WHERE id = ?', [$id]);
        $rec = $this->app->service(BankingService::class)->reconciliation($id);
        $show = $req->query('show', 'unmatched');
        $where = $show === 'unmatched' ? 'AND bm.id IS NULL' : '';
        $lines = $this->db->all(
            "SELECT t.*, bm.payment_id, bm.expense_id, p.reference_no AS payment_ref, p.receipt_no, e.payee AS expense_payee
             FROM bank_transactions t
             LEFT JOIN bank_matches bm ON bm.bank_transaction_id = t.id
             LEFT JOIN payments p ON p.id = bm.payment_id
             LEFT JOIN expenses e ON e.id = bm.expense_id
             WHERE t.bank_account_id = ? $where ORDER BY t.txn_date DESC, t.id DESC LIMIT 500",
            [$id]
        );
        $method = $rec['account']['ledger_account_code'] === '1100' ? 'momo' : 'bank';
        $openPayments = $this->db->all(
            "SELECT p.id, p.amount, p.reference_no, p.paid_on, COALESCE(m.full_name, h.name) payer
             FROM payments p JOIN obligations o ON o.id = p.obligation_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             LEFT JOIN bank_matches bm ON bm.payment_id = p.id
             WHERE p.status = 'confirmed' AND p.method = ? AND bm.id IS NULL ORDER BY p.paid_on DESC LIMIT 500",
            [$method]
        );
        $openExpenses = $this->db->all(
            "SELECT e.id, e.amount, e.paid_reference, e.paid_on, e.payee FROM expenses e
             LEFT JOIN bank_matches bm ON bm.expense_id = e.id
             WHERE e.status = 'paid' AND e.paid_method = ? AND bm.id IS NULL ORDER BY e.paid_on DESC LIMIT 500",
            [$method]
        );
        return $this->view('banking/account', ['title' => $rec['account']['label']] + compact('rec', 'lines', 'openPayments', 'openExpenses', 'show'));
    }

    public function storeAccount(Request $req): never
    {
        $d = (new Validator($req))
            ->required('label', 'Account label', 120)
            ->required('institution', 'Bank or network', 120)
            ->pattern('account_last4', 'Last four digits', '/^\d{4}$/', 'must be four digits.', false)
            ->in('ledger_account_code', 'account type', ['1100', '1200'])
            ->money('opening_balance', 'Opening balance', true)
            ->validate();
        $id = $this->app->service(BankingService::class)->addAccount($d, $this->userId());
        $this->redirect('banking/account', ['id' => $id], 'Account added.');
    }

    public function storeTransaction(Request $req): never
    {
        $d = (new Validator($req))
            ->id('bank_account_id', 'account')
            ->date('txn_date', 'Date')
            ->in('direction', 'direction', ['credit', 'debit'])
            ->money('amount', 'Amount')
            ->required('reference_no', 'Statement reference', 100)
            ->optional('description', 'Description')
            ->validate();
        $this->app->service(BankingService::class)->addTransaction($d, $this->userId());
        $this->redirect('banking/account', ['id' => $d['bank_account_id']], 'Statement line added.');
    }

    public function import(Request $req): never
    {
        $id = $req->int('bank_account_id');
        $file = $req->file('statement');
        if (!$file || $file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new DomainException('Choose a CSV file to import.');
        }
        if ($file['size'] > 2 * 1024 * 1024) {
            throw new DomainException('Statement files must be 2 MB or smaller.');
        }
        $r = $this->app->service(BankingService::class)->importCsv($id, $file['tmp_name'], $this->userId());
        foreach (array_slice($r['errors'], 0, 5) as $err) {
            Session::flash('warning', $err);
        }
        $this->redirect('banking/account', ['id' => $id], "Imported {$r['imported']} lines; skipped {$r['skipped']} already on file.");
    }

    public function match(Request $req): never
    {
        $txn = $req->int('bank_transaction_id');
        [$type, $rid] = array_pad(explode(':', $req->input('target')), 2, '0');
        $this->app->service(BankingService::class)->match(
            $txn,
            $type === 'p' ? (int) $rid : null,
            $type === 'e' ? (int) $rid : null,
            $this->userId()
        );
        $acct = (int) $this->db->value('SELECT bank_account_id FROM bank_transactions WHERE id = ?', [$txn]);
        $this->redirect('banking/account', ['id' => $acct], 'Matched.');
    }

    public function unmatch(Request $req): never
    {
        $txn = $req->int('bank_transaction_id');
        $this->app->service(BankingService::class)->unmatch($txn, $this->userId());
        $acct = (int) $this->db->value('SELECT bank_account_id FROM bank_transactions WHERE id = ?', [$txn]);
        $this->redirect('banking/account', ['id' => $acct, 'show' => 'all'], 'Match removed.', 'info');
    }
}
