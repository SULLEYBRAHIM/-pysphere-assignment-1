<?php
require __DIR__ . '/includes/bootstrap.php';
require_admin();
$depts = departments();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    $id = (int)($_POST['id'] ?? 0);
    if ($action === 'save') {
        $data = [
            trim($_POST['staff_no'] ?? '') ?: null,
            trim($_POST['full_name'] ?? ''),
            trim($_POST['rank_title'] ?? '') ?: null,
            (int)($_POST['department_id'] ?? 0),
            in_array($_POST['gender'] ?? '', ['F', 'M'], true) ? $_POST['gender'] : null,
            trim($_POST['phone'] ?? '') ?: null,
            trim($_POST['email'] ?? '') ?: null,
            ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active',
            (int)($_POST['sort_order'] ?? 0),
        ];
        if ($data[1] === '') {
            flash('error', 'Enter the staff member\'s name.');
        } elseif ($data[6] && !filter_var($data[6], FILTER_VALIDATE_EMAIL)) {
            flash('error', 'That email address does not look right.');
        } else {
            try {
                if ($id) {
                    q('UPDATE staff SET staff_no=?, full_name=?, rank_title=?, department_id=?, gender=?, phone=?, email=?, status=?, sort_order=? WHERE id=?',
                      array_merge($data, [$id]));
                    audit('staff_update', "#$id {$data[1]}");
                    flash('success', "Saved {$data[1]}.");
                } else {
                    if ($data[8] === 0) {
                        $data[8] = (int)q('SELECT COALESCE(MAX(sort_order),0)+1 FROM staff WHERE department_id = ?', [$data[3]])->fetchColumn();
                    }
                    q('INSERT INTO staff (staff_no, full_name, rank_title, department_id, gender, phone, email, status, sort_order) VALUES (?,?,?,?,?,?,?,?,?)', $data);
                    audit('staff_add', $data[1]);
                    flash('success', "Added {$data[1]}.");
                }
            } catch (PDOException $ex) {
                flash('error', $ex->getCode() === '23000' ? 'That staff number is already used.' : 'Could not save: ' . $ex->getMessage());
            }
        }
    } elseif ($action === 'delete' && $id) {
        $name = q('SELECT full_name FROM staff WHERE id = ?', [$id])->fetchColumn();
        q('DELETE FROM staff WHERE id = ?', [$id]);
        audit('staff_delete', "#$id $name");
        flash('success', "Deleted $name and all their roster entries.");
    }
    redirect('staff.php' . (isset($_GET['show']) ? '?show=' . urlencode($_GET['show']) : ''));
}

$show = $_GET['show'] ?? 'active';
$where = $show === 'all' ? '' : "WHERE s.status = '" . ($show === 'inactive' ? 'inactive' : 'active') . "'";
$list = q("SELECT s.*, d.name dept, u.username FROM staff s JOIN departments d ON d.id = s.department_id
           LEFT JOIN users u ON u.staff_id = s.id $where ORDER BY d.id, s.sort_order, s.full_name")->fetchAll();
$edit = isset($_GET['edit']) ? q('SELECT * FROM staff WHERE id = ?', [(int)$_GET['edit']])->fetch() : null;

$pageTitle = 'Staff';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1>Staff</h1>
  <div class="toolbar">
    <?php foreach (['active' => 'Active', 'inactive' => 'Inactive', 'all' => 'All'] as $k => $lbl): ?>
      <a class="btn <?= $show === $k ? 'btn-primary' : 'btn-light' ?>" href="?show=<?= $k ?>"><?= $lbl ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="grid-side">
  <section class="card">
    <table class="table">
      <thead><tr><th>#</th><th>Name</th><th>Rank</th><th>Department</th><th>Phone</th><th>Login</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($list as $s): ?>
        <tr class="<?= $s['status'] === 'inactive' ? 'dim' : '' ?>">
          <td class="muted"><?= (int)$s['sort_order'] ?></td>
          <td><a href="my_roster.php?staff_id=<?= $s['id'] ?>"><?= e($s['full_name']) ?></a>
            <?php if ($s['staff_no']): ?><br><small class="muted"><?= e($s['staff_no']) ?></small><?php endif; ?></td>
          <td><?= e($s['rank_title'] ?? '') ?></td>
          <td><?= e($s['dept']) ?></td>
          <td><?= $s['phone'] ? '<a href="tel:' . e($s['phone']) . '">' . e($s['phone']) . '</a>' : '' ?></td>
          <td><?= $s['username'] ? e($s['username']) : '<a href="users.php?staff_id=' . $s['id'] . '" class="small">create</a>' ?></td>
          <td class="actions"><a href="?edit=<?= $s['id'] ?>&show=<?= e($show) ?>" class="btn btn-light btn-sm">Edit</a></td>
        </tr>
      <?php endforeach; ?>
      <?php if (!$list): ?><tr><td colspan="7" class="muted">No staff here.</td></tr><?php endif; ?>
      </tbody>
    </table>
  </section>

  <form method="post" class="card">
    <h2><?= $edit ? 'Edit ' . e($edit['full_name']) : 'Add staff member' ?></h2>
    <?= csrf_field() ?>
    <input type="hidden" name="action" value="save">
    <input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
    <label>Full name <input name="full_name" required maxlength="120" value="<?= e($edit['full_name'] ?? '') ?>"></label>
    <div class="row-2">
      <label>Rank <input name="rank_title" maxlength="80" list="ranks" value="<?= e($edit['rank_title'] ?? '') ?>" placeholder="e.g. SSN"></label>
      <label>Staff number <input name="staff_no" maxlength="30" value="<?= e($edit['staff_no'] ?? '') ?>"></label>
    </div>
    <datalist id="ranks">
      <?php foreach (['DDNS', 'PNO', 'SNO', 'NO', 'SSN', 'SN', 'Staff Midwife', 'Senior Staff Midwife', 'CHN', 'Senior CHN', 'Enrolled Nurse', 'Health Care Assistant', 'Physician Assistant', 'Medical Assistant', 'Lab Technician', 'Pharmacy Technician', 'Orderly'] as $r): ?>
        <option value="<?= e($r) ?>"><?php endforeach; ?>
    </datalist>
    <label>Department
      <select name="department_id"><?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= (int)($edit['department_id'] ?? 1) === (int)$d['id'] ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    </label>
    <div class="row-2">
      <label>Gender <select name="gender"><option value="">—</option>
        <option value="F" <?= ($edit['gender'] ?? '') === 'F' ? 'selected' : '' ?>>Female</option>
        <option value="M" <?= ($edit['gender'] ?? '') === 'M' ? 'selected' : '' ?>>Male</option></select></label>
      <label>Phone <input name="phone" maxlength="20" value="<?= e($edit['phone'] ?? '') ?>" placeholder="024 000 0000"></label>
    </div>
    <label>Email <input type="email" name="email" maxlength="120" value="<?= e($edit['email'] ?? '') ?>"></label>
    <div class="row-2">
      <label>Status <select name="status">
        <option value="active">Active</option>
        <option value="inactive" <?= ($edit['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive (transferred, retired…)</option></select></label>
      <label>Order on roster <input type="number" name="sort_order" value="<?= (int)($edit['sort_order'] ?? 0) ?>" min="0"></label>
    </div>
    <button class="btn btn-primary"><?= $edit ? 'Save changes' : 'Add staff' ?></button>
    <?php if ($edit): ?><a href="staff.php" class="btn btn-light">Cancel</a><?php endif; ?>
  </form>
  <?php if ($edit): ?>
  <form method="post" class="card danger-zone" data-confirm="Delete <?= e($edit['full_name']) ?> and every roster entry and leave record for them? Mark them Inactive instead if you want to keep their history.">
    <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$edit['id'] ?>">
    <p class="small muted">To keep past rosters intact, set the status to Inactive. Deleting removes their history too.</p>
    <button class="btn btn-danger-light">Delete staff member</button>
  </form>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php';
