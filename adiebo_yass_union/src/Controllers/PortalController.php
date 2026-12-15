<?php
declare(strict_types=1);

namespace Ayu\Controllers;

use Ayu\Core\Controller;
use Ayu\Core\HttpException;
use Ayu\Core\Request;
use Ayu\Services\MemberService;

/** Member self-service: a member sees only their own records. */
final class PortalController extends Controller
{
    private function memberId(): int
    {
        $id = (int) ($this->auth->user()['member_id'] ?? 0);
        if ($id <= 0) {
            throw new HttpException(403, 'This account is not linked to a member record. Ask the administrator.');
        }
        return $id;
    }

    public function index(Request $req): string
    {
        $memberId = $this->memberId();
        $member = $this->findOr404('SELECT m.*, h.name household FROM members m LEFT JOIN household_members hm ON hm.member_id = m.id LEFT JOIN households h ON h.id = hm.household_id WHERE m.id = ?', [$memberId]);
        $statement = $this->app->service(MemberService::class)->statement($memberId);
        $news = $this->db->all("SELECT title, body, created_at FROM announcements WHERE audience = 'everyone' AND (expires_on IS NULL OR expires_on >= CURDATE()) ORDER BY pinned DESC, created_at DESC LIMIT 5");
        $meetings = $this->db->all("SELECT title, meeting_at, venue FROM meetings WHERE meeting_type <> 'executive' AND status = 'scheduled' AND meeting_at >= NOW() ORDER BY meeting_at LIMIT 5");
        return $this->view('portal/index', ['title' => 'My account'] + compact('member', 'statement', 'news', 'meetings'));
    }

    public function receipt(Request $req): string
    {
        $memberId = $this->memberId();
        $householdId = (int) $this->db->value('SELECT household_id FROM household_members WHERE member_id = ?', [$memberId]);
        $payment = $this->db->one(
            "SELECT p.*, c.title AS campaign, COALESCE(m.full_name, h.name) AS payer, m.membership_no, h.name AS household,
                    ru.full_name AS recorder, vu.full_name AS reviewer
             FROM payments p JOIN obligations o ON o.id = p.obligation_id JOIN campaigns c ON c.id = o.campaign_id
             LEFT JOIN members m ON m.id = o.member_id LEFT JOIN households h ON h.id = o.household_id
             JOIN users ru ON ru.id = p.recorded_by LEFT JOIN users vu ON vu.id = p.reviewed_by
             WHERE p.id = ? AND p.status IN ('confirmed','reversed') AND (o.member_id = ? OR (o.household_id IS NOT NULL AND o.household_id = ?))",
            [$req->int('id', true), $memberId, $householdId]
        );
        if (!$payment) {
            throw new HttpException(404);
        }
        return $this->app->view->render('print/receipt', ['title' => 'Official receipt', 'payment' => $payment, 'back' => url('portal')], 'layouts/print');
    }
}
