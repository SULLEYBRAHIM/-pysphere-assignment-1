<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\Request;
use Ayu\Core\Validator;

final class ElectionController extends Controller
{
    public function index(Request $req): string
    {
        $elections = $this->db->all('SELECT e.*, (SELECT COUNT(*) FROM office_terms t WHERE t.election_id = e.id) terms FROM elections e ORDER BY election_date DESC');
        $current = $this->db->all('SELECT t.*, m.full_name, e.title election FROM office_terms t JOIN members m ON m.id = t.member_id LEFT JOIN elections e ON e.id = t.election_id WHERE t.ends_on IS NULL OR t.ends_on >= CURDATE() ORDER BY t.office');
        $past = $this->db->all('SELECT t.*, m.full_name, e.title election FROM office_terms t JOIN members m ON m.id = t.member_id LEFT JOIN elections e ON e.id = t.election_id WHERE t.ends_on < CURDATE() ORDER BY t.ends_on DESC LIMIT 100');
        $members = $this->db->pairs("SELECT id, full_name FROM members WHERE status = 'active' ORDER BY full_name");
        return $this->view('elections/index', ['title' => 'Elections and offices'] + compact('elections', 'current', 'past', 'members'));
    }

    public function store(Request $req): never
    {
        $d = (new Validator($req))->required('title', 'Title', 180)->date('election_date', 'Election date')->text('notes', 'Notes')->validate();
        $id = $this->db->insert('elections', $d + ['created_by' => $this->userId()]);
        $this->audit('election.created', 'election', $id);
        $this->redirect('elections', [], 'Election recorded.');
    }

    public function storeTerm(Request $req): never
    {
        $d = (new Validator($req))
            ->id('election_id', 'election', false)
            ->required('office', 'Office', 80)
            ->id('member_id', 'member')
            ->date('starts_on', 'Start date')
            ->date('ends_on', 'End date', false)
            ->validate();
        if ($d['ends_on'] && $d['ends_on'] < $d['starts_on']) {
            throw new \Ayu\Core\DomainException('The term cannot end before it starts.');
        }
        $id = $this->db->insert('office_terms', $d + ['recorded_by' => $this->userId()]);
        $this->audit('office_term.created', 'office_term', $id);
        $this->redirect('elections', [], 'Office holder recorded.');
    }
}
