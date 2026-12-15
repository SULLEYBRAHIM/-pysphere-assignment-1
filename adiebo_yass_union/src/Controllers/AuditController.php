<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;

final class AuditController extends Controller
{
    public function index(Request $req): string
    {
        $where = ['1 = 1'];
        $params = [];
        if ($req->int('user_id', true)) { $where[] = 'a.user_id = ?'; $params[] = $req->int('user_id', true); }
        if (($action = $req->query('action')) !== '') { $where[] = 'a.action LIKE ?'; $params[] = $action . '%'; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('from'))) { $where[] = 'a.created_at >= ?'; $params[] = $req->query('from') . ' 00:00:00'; }
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $req->query('to'))) { $where[] = 'a.created_at <= ?'; $params[] = $req->query('to') . ' 23:59:59'; }
        $w = implode(' AND ', $where);
        $pager = $this->paginate("SELECT COUNT(*) FROM audit_logs a WHERE $w", $params, $req, 50);
        $logs = $this->db->all("SELECT a.*, u.username FROM audit_logs a LEFT JOIN users u ON u.id = a.user_id WHERE $w ORDER BY a.id DESC" . $pager->sql(), $params);
        $users = $this->db->pairs('SELECT id, username FROM users ORDER BY username');
        $actions = array_column($this->db->all("SELECT DISTINCT SUBSTRING_INDEX(action, '.', 1) a FROM audit_logs ORDER BY a"), 'a');
        return $this->view('audit/index', ['title' => 'Audit trail'] + compact('logs', 'pager', 'users', 'actions'));
    }
}
