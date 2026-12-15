<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Services\LedgerService;

final class LedgerController extends Controller
{
    public function index(Request $req): string
    {
        $from = preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('from')) ? $req->query('from') : null;
        $to = preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('to')) ? $req->query('to') : null;
        $trial = $this->app->service(LedgerService::class)->trialBalance($from, $to);
        $account = $req->query('account');
        $where = ['1 = 1'];
        $params = [];
        if ($from) { $where[] = 'je.entry_date >= ?'; $params[] = $from; }
        if ($to) { $where[] = 'je.entry_date <= ?'; $params[] = $to; }
        if ($account !== '') { $where[] = 'EXISTS (SELECT 1 FROM journal_lines x WHERE x.entry_id = je.id AND x.account_code = ?)'; $params[] = $account; }
        $w = implode(' AND ', $where);
        $pager = $this->paginate("SELECT COUNT(*) FROM journal_entries je WHERE $w", $params, $req, 30);
        $entries = $this->db->all(
            "SELECT je.*, u.full_name, (SELECT SUM(debit) FROM journal_lines l WHERE l.entry_id = je.id) AS total
             FROM journal_entries je JOIN users u ON u.id = je.created_by WHERE $w ORDER BY je.entry_date DESC, je.id DESC" . $pager->sql(),
            $params
        );
        $accounts = $this->db->pairs("SELECT code, CONCAT(code, ' ', name) FROM accounts ORDER BY code");
        return $this->view('ledger/index', ['title' => 'Ledger'] + compact('trial', 'entries', 'pager', 'accounts', 'from', 'to', 'account'));
    }

    public function entry(Request $req): string
    {
        $id = $req->int('id', true);
        $entry = $this->findOr404('SELECT je.*, u.full_name FROM journal_entries je JOIN users u ON u.id = je.created_by WHERE je.id = ?', [$id]);
        $lines = $this->db->all(
            'SELECT l.*, a.name, f.name AS fund FROM journal_lines l JOIN accounts a ON a.code = l.account_code LEFT JOIN funds f ON f.id = l.fund_id WHERE l.entry_id = ? ORDER BY l.debit DESC, l.id',
            [$id]
        );
        return $this->view('ledger/entry', ['title' => 'Journal entry #' . $id] + compact('entry', 'lines'));
    }
}
