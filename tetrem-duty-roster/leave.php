<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$admin = is_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    if ($action === 'request') {
        $sid   = $admin ? (int)($_POST['staff_id'] ?? 0) : (int)$u['staff_id'];
        $type  = $_POST['leave_type'] ?? 'Annual';
        $start = $_POST['start_date'] ?? '';
        $end   = $_POST['end_date'] ?? '';
        $valid = ['Annual', 'Sick', 'Maternity', 'Study', 'Casual', 'Compassionate', 'Other'];
        if (!$sid) {
            flash('error', 'Your login is not linked to a staff record. Ask the in-charge.');
        } elseif (!in_array($type, $valid, true) || !strtotime($start) || !strtotime($end) || $end < $start) {
            flash('error', 'Check the leave type and dates. The end date cannot be before the start.');
        } else {
            $overlap = q("SELECT COUNT(*) FROM leave_requests WHERE staff_id = ? AND status IN ('pending','approved') AND start_date <= ? AND end_date >= ?",
                         [$sid, $end, $start])->fetchColumn();
            if ($overlap) {
                flash('error', 'There is already a pending or approved leave request covering some of those days.');
            } else {
                // The in-charge can record leave as approved straight away
                $status = $admin && !empty($_POST['approve_now']) ? 'approved' : 'pending';
                q('INSERT INTO leave_requests (staff_id, leave_type, start_date, end_date, reason, status, reviewed_by, reviewed_at) VALUES (?,?,?,?,?,?,?,?)',
                  [$sid, $type, $start, $end, trim($_POST['reason'] ?? '') ?: null, $status,
                   $status === 'approved' ? $u['id'] : null, $status === 'approved' ? date('Y-m-d H:i:s') : null]);
                $lid = (int)db()->lastInsertId();
                if ($status === 'approved') {
                    apply_leave_to_roster(q('SELECT * FROM leave_requests WHERE id = ?', [$lid])->fetch());
                }
                audit('leave_request', "#$lid staff $sid $type $start to $end ($status)");
                flash('success', $status === 'approved' ? 'Leave recorded and marked L on the roster.' : 'Leave request sent to the in-charge.');
            }
        }
    } elseif (in_array($action, ['approve', 'reject', 'cancel'], true)) {
        $l = q('SELECT * FROM leave_requests WHERE id = ?', [(int)($_POST['id'] ?? 0)])->fetch();
        if (!$l) {
            flash('error', 'Leave request not found.');
        } elseif ($action === 'cancel') {
            if (!$admin && (int)$l['staff_id'] !== (int)$u['staff_id']) { exit('Not yours.'); }
            if ($l['status'] === 'approved') { remove_leave_from_roster($l); }
            q("UPDATE leave_requests SET status = 'cancelled' WHERE id = ?", [$l['id']]);
            audit('leave_cancel', "#{$l['id']}");
            flash('success', 'Leave cancelled.' . ($l['status'] === 'approved' ? ' The L days were removed from the roster; fill those days again.' : ''));
        } else {
            if (!$admin) { exit('Only the in-charge can approve leave.'); }
            $status = $action === 'approve' ? 'approved' : 'rejected';
            q('UPDATE leave_requests SET status = ?, reviewed_by = ?, reviewed_at = NOW(), review_note = ? WHERE id = ?',
              [$status, $u['id'], trim($_POST['review_note'] ?? '') ?: null, $l['id']]);
            if ($status === 'approved') {
                $n = apply_leave_to_roster($l);
                flash('success', "Approved. $n day(s) marked L on the roster. Check the roster for any shift that is now short.");
            } else {
                flash('success', 'Leave request rejected.');
            }
            audit('leave_' . $status, "#{$l['id']}");
        }
    }
    redirect('leave.php');
}

$filter = $_GET['status'] ?? ($admin ? 'pending' : 'all');
$params = [];
$where = [];
if (!$admin) { $where[] = 'l.staff_id = ?'; $params[] = (int)$u['staff_id']; }
if (in_array($filter, ['pending', 'approved', 'rejected', 'cancelled'], true)) { $where[] = 'l.status = ?'; $params[] = $filter; }
$list = q('SELECT l.*, s.full_name, r.username reviewer FROM leave_requests l JOIN staff s ON s.id = l.staff_id
           LEFT JOIN users r ON r.id = l.reviewed_by ' . ($where ? 'WHERE ' . implode(' AND ', $where) : '') .
          ' ORDER BY l.status = "pending" DESC, l.start_date DESC LIMIT 200', $params)->fetchAll();
$staffList = $admin ? q("SELECT id, full_name FROM staff WHERE status = 'active' ORDER BY full_name")->fetchAll() : [];

$pageTitle = 'Leave';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1>Leave</h1>
  <div class="toolbar">
    <?php foreach (['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'all' => 'All'] as $k => $lbl): ?>
      <a class="btn <?= $filter === $k ? 'btn-primary' : 'btn-light' ?>" href="?status=<?= $k ?>"><?= $lbl ?></a>
    <?php endforeach; ?>
  </div>
</div>
<div class="grid-side">
  <section class="card">
    <table class="table">
      <thead><tr><?php if ($admin): ?><th>Staff</th><?php endif; ?><th>Type</th><th>Dates</th><th>Days</th><th>Reason</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $l): $daysN = (int)((strtotime($l['end_date']) - strtotime($l['start_date'])) / 86400) + 1; ?>
        <tr>
          <?php if ($admin): ?><td><?= e($l['full_name']) ?></td><?php endif; ?>
          <td><?= e($l['leave_type']) ?></td>
          <td><?= date('j M', strtotime($l['start_date'])) ?> – <?= date('j M Y', strtotime($l['end_date'])) ?></td>
          <td><?= $daysN ?></td>
          <td class="small"><?= e($l['reason']) ?><?php if ($l['review_note']): ?><br><em class="muted">In-charge: <?= e($l['review_note']) ?></em><?php endif; ?></td>
          <td><span class="pill pill-<?= ['pending' => 'amber', 'approved' => 'green', 'rejected' => 'red', 'cancelled' => 'grey'][$l['status']] ?>"><?= e($l['status']) ?></span></td>
          <td class="actions wrap">
            <?php if ($admin && $l['status'] === 'pending'): ?>
              <form method="post" class="inline-form">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>">
                <input name="review_note" placeholder="Note (optional)" class="note-input">
                <button name="action" value="approve" class="btn btn-success btn-sm">Approve</button>
                <button name="action" value="reject" class="btn btn-danger-light btn-sm">Reject</button>
              </form>
            <?php endif; ?>
            <?php if (in_array($l['status'], ['pending', 'approved'], true) && ($admin || $l['end_date'] >= date('Y-m-d'))): ?>
              <form method="post" class="inline-form" data-confirm="Cancel this leave?">
                <?= csrf_field() ?><input type="hidden" name="id" value="<?= $l['id'] ?>">
                <button name="action" value="cancel" class="btn btn-light btn-sm">Cancel</button>
              </form>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="7" class="muted">Nothing here.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <form method="post" class="card">
    <h2><?= $admin ? 'Record leave' : 'Request leave' ?></h2>
    <?= csrf_field() ?><input type="hidden" name="action" value="request">
    <?php if ($admin): ?>
      <label>Staff member <select name="staff_id" required><?php foreach ($staffList as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?></select></label>
    <?php endif; ?>
    <label>Type <select name="leave_type"><?php foreach (['Annual', 'Sick', 'Maternity', 'Study', 'Casual', 'Compassionate', 'Other'] as $t): ?><option><?= $t ?></option><?php endforeach; ?></select></label>
    <div class="row-2">
      <label>From <input type="date" name="start_date" required></label>
      <label>To <input type="date" name="end_date" required></label>
    </div>
    <label>Reason <input name="reason" maxlength="255"></label>
    <?php if ($admin): ?><label class="check"><input type="checkbox" name="approve_now" value="1" checked> Approve now and mark the days L on the roster</label><?php endif; ?>
    <button class="btn btn-primary"><?= $admin ? 'Save leave' : 'Send request' ?></button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
