<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class WelfareController extends Controller
{
    public const TYPES = ['wedding' => 'Wedding', 'naming' => 'Naming ceremony', 'funeral' => 'Funeral', 'illness' => 'Illness / hospital', 'other' => 'Other'];

    public function index(Request $req): string
    {
        $events = $this->db->all(
            "SELECT w.*, m.full_name beneficiary,
                (SELECT COUNT(*) FROM campaigns c WHERE c.welfare_event_id = w.id) campaigns,
                (SELECT COALESCE(SUM(p.amount),0) FROM payments p JOIN obligations o ON o.id = p.obligation_id JOIN campaigns c ON c.id = o.campaign_id WHERE c.welfare_event_id = w.id AND p.status = 'confirmed') collected,
                (SELECT COALESCE(SUM(amount),0) FROM expenses e WHERE e.welfare_event_id = w.id AND e.status = 'paid') paid_out
             FROM welfare_events w LEFT JOIN members m ON m.id = w.beneficiary_member_id ORDER BY w.event_date DESC LIMIT 200"
        );
        $members = $this->db->pairs("SELECT id, full_name FROM members ORDER BY full_name");
        return $this->view('welfare/index', ['title' => 'Welfare', 'types' => self::TYPES] + compact('events', 'members'));
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))
            ->in('event_type', 'event type', array_keys(self::TYPES))
            ->required('title', 'Description', 180)
            ->date('event_date', 'Event date')
            ->id('beneficiary_member_id', 'member', false)
            ->text('notes', 'Notes')
            ->validate();
        $id = $this->db->insert('welfare_events', $d + ['created_by' => $this->userId()]);
        $this->audit('welfare.created', 'welfare_event', $id);
        $this->redirect('welfare', [], 'Welfare event recorded. You can now start a contribution campaign linked to it.');
    }
}
