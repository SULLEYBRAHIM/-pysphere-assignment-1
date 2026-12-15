<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class AnnouncementController extends Controller
{
    public function index(Request $req): string
    {
        $manage = $this->auth->can('announcements.manage');
        $audience = $this->auth->user()['role'] === 'member' ? "AND a.audience = 'everyone'" : '';
        $expiry = $manage ? '' : 'AND (a.expires_on IS NULL OR a.expires_on >= CURDATE())';
        $items = $this->db->all("SELECT a.*, u.full_name author FROM announcements a JOIN users u ON u.id = a.created_by WHERE 1 = 1 $audience $expiry ORDER BY a.pinned DESC, a.created_at DESC LIMIT 100");
        return $this->view('announcements/index', ['title' => 'Announcements', 'items' => $items, 'manage' => $manage]);
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))
            ->required('title', 'Title', 180)
            ->text('body', 'Message', true, 10000)
            ->in('audience', 'audience', ['everyone', 'executives'])
            ->date('expires_on', 'Expiry date', false)
            ->bool('pinned')
            ->validate();
        $id = $this->db->insert('announcements', $d + ['created_by' => $this->userId()]);
        $this->audit('announcement.created', 'announcement', $id);
        $this->redirect('announcements', [], 'Announcement published.');
    }

    public function delete(Request $req): never
    {
        $id = $req->int('id');
        $this->db->run('DELETE FROM announcements WHERE id = ?', [$id]);
        $this->audit('announcement.deleted', 'announcement', $id);
        $this->redirect('announcements', [], 'Announcement removed.', 'info');
    }
}
