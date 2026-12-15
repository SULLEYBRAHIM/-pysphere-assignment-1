<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class MeetingController extends Controller
{
    public function index(Request $req): string
    {
        $meetings = $this->db->all(
            "SELECT mt.*, SUM(a.status = 'present') present, COUNT(a.member_id) marked
             FROM meetings mt LEFT JOIN attendance a ON a.meeting_id = mt.id
             GROUP BY mt.id ORDER BY mt.meeting_at DESC LIMIT 200"
        );
        return $this->view('meetings/index', ['title' => 'Meetings', 'meetings' => $meetings]);
    }

    private function validated(Request $req): array
    {
        return (new Validator($req))
            ->required('title', 'Title', 180)
            ->in('meeting_type', 'meeting type', ['general', 'executive', 'emergency'])
            ->datetime('meeting_at', 'Date and time')
            ->optional('venue', 'Venue', 180)
            ->text('agenda', 'Agenda')
            ->validate();
    }

    public function store(Request $req): never
    {
        $d = $this->validated($req) + ['created_by' => $this->userId()];
        $id = $this->db->insert('meetings', $d);
        $this->audit('meeting.created', 'meeting', $id);
        $this->redirect('meetings/show', ['id' => $id], 'Meeting scheduled.');
    }

    public function update(Request $req): never
    {
        $id = $req->int('id');
        $this->findOr404('SELECT id FROM meetings WHERE id = ?', [$id]);
        $d = $this->validated($req);
        $d += (new Validator($req))->text('minutes', 'Minutes', false, 200000)->in('status', 'status', ['scheduled', 'held', 'cancelled'])->validate();
        $this->db->update('meetings', $d, 'id = ?', [$id]);
        $this->audit('meeting.updated', 'meeting', $id);
        $this->redirect('meetings/show', ['id' => $id], 'Meeting saved.');
    }

    public function show(Request $req): string
    {
        $id = $req->int('id', true);
        $meeting = $this->findOr404('SELECT mt.*, u.full_name creator FROM meetings mt JOIN users u ON u.id = mt.created_by WHERE mt.id = ?', [$id]);
        $roster = $this->db->all(
            "SELECT m.id, m.full_name, m.membership_no, a.status
             FROM members m LEFT JOIN attendance a ON a.member_id = m.id AND a.meeting_id = ?
             WHERE m.status = 'active' OR a.status IS NOT NULL ORDER BY m.full_name",
            [$id]
        );
        $counts = ['present' => 0, 'absent' => 0, 'excused' => 0];
        foreach ($roster as $r) {
            if ($r['status']) $counts[$r['status']]++;
        }
        return $this->view('meetings/show', ['title' => $meeting['title']] + compact('meeting', 'roster', 'counts'));
    }

    public function attendance(Request $req): never
    {
        $id = $req->int('meeting_id');
        $this->findOr404('SELECT id FROM meetings WHERE id = ?', [$id]);
        $marks = $req->array('status');
        $n = 0;
        $this->db->transaction(function () use ($marks, $id, &$n) {
            $stmt = $this->db->pdo()->prepare(
                'INSERT INTO attendance (meeting_id, member_id, status, recorded_by) VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status = VALUES(status), recorded_by = VALUES(recorded_by)'
            );
            foreach ($marks as $memberId => $status) {
                if (ctype_digit((string) $memberId) && in_array($status, ['present', 'absent', 'excused'], true)) {
                    $stmt->execute([$id, (int) $memberId, $status, $this->userId()]);
                    $n++;
                }
            }
            $this->db->run("UPDATE meetings SET status = 'held' WHERE id = ? AND status = 'scheduled' AND meeting_at <= NOW()", [$id]);
        });
        $this->audit('meeting.attendance', 'meeting', $id, ['marked' => $n]);
        $this->redirect('meetings/show', ['id' => $id], "Attendance saved for $n members.");
    }
}
