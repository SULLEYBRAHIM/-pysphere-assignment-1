<?php
// Shift types, departments and roster rules
require __DIR__ . '/includes/bootstrap.php';
require_admin();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'shift_save') {
            $code = strtoupper(trim($_POST['code'] ?? ''));
            if (!preg_match('/^[A-Z]{1,3}$/', $code)) { throw new RuntimeException('A shift code is 1 to 3 letters.'); }
            $vals = [
                trim($_POST['name'] ?? '') ?: $code,
                ($_POST['start_time'] ?? '') ?: null,
                ($_POST['end_time'] ?? '') ?: null,
                max(0, (float)($_POST['hours'] ?? 0)),
                empty($_POST['is_duty']) ? 0 : 1,
                max(0, (int)($_POST['min_staff'] ?? 0)),
                preg_match('/^#[0-9a-f]{6}$/i', $_POST['color'] ?? '') ? $_POST['color'] : '#888888',
                (int)($_POST['sort_order'] ?? 0),
            ];
            q('INSERT INTO shift_types (code, name, start_time, end_time, hours, is_duty, min_staff, color, sort_order) VALUES (?,?,?,?,?,?,?,?,?)
               ON DUPLICATE KEY UPDATE name=VALUES(name), start_time=VALUES(start_time), end_time=VALUES(end_time), hours=VALUES(hours),
               is_duty=VALUES(is_duty), min_staff=VALUES(min_staff), color=VALUES(color), sort_order=VALUES(sort_order)',
              array_merge([$code], $vals));
            audit('shift_save', $code);
            flash('success', "Shift $code saved.");
        } elseif ($action === 'shift_delete') {
            $code = $_POST['code'] ?? '';
            $used = q('SELECT COUNT(*) FROM roster_entries WHERE shift_code = ?', [$code])->fetchColumn();
            if (in_array($code, ['X', 'L'], true)) { throw new RuntimeException('Off duty (X) and Leave (L) are used by the system and cannot be deleted.'); }
            if ($used) { throw new RuntimeException("Shift $code is used in $used roster cells. Change those first."); }
            q('DELETE FROM shift_types WHERE code = ?', [$code]);
            audit('shift_delete', $code);
            flash('success', "Shift $code deleted.");
        } elseif ($action === 'dept_add') {
            $name = trim($_POST['name'] ?? '');
            if ($name === '') { throw new RuntimeException('Enter a department name.'); }
            q('INSERT INTO departments (name) VALUES (?)', [$name]);
            audit('dept_add', $name);
            flash('success', "Department $name added.");
        } elseif ($action === 'dept_rename') {
            q('UPDATE departments SET name = ? WHERE id = ?', [trim($_POST['name'] ?? ''), (int)$_POST['id']]);
            flash('success', 'Department renamed.');
        } elseif ($action === 'dept_delete') {
            $id = (int)$_POST['id'];
            if (q('SELECT COUNT(*) FROM staff WHERE department_id = ?', [$id])->fetchColumn()) {
                throw new RuntimeException('Move the staff in this department elsewhere first.');
            }
            q('DELETE FROM roster_months WHERE department_id = ?', [$id]);
            q('DELETE FROM departments WHERE id = ?', [$id]);
            flash('success', 'Department deleted.');
        } elseif ($action === 'rules') {
            $rules = [
                'facility_name'          => trim($_POST['facility_name'] ?? '') ?: 'Tetrem Health Centre',
                'facility_location'      => trim($_POST['facility_location'] ?? ''),
                'max_consecutive_days'   => (string)max(1, (int)$_POST['max_consecutive_days']),
                'night_block_length'     => (string)max(1, (int)$_POST['night_block_length']),
                'rest_days_after_nights' => (string)max(1, (int)$_POST['rest_days_after_nights']),
            ];
            foreach ($rules as $k => $v) {
                q('INSERT INTO settings (name, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value = VALUES(value)', [$k, $v]);
            }
            audit('settings', json_encode($rules));
            flash('success', 'Settings saved.');
        }
    } catch (RuntimeException $ex) {
        flash('error', $ex->getMessage());
    } catch (PDOException $ex) {
        flash('error', $ex->getCode() === '23000' ? 'That name or code already exists.' : 'Database error: ' . $ex->getMessage());
    }
    redirect('settings.php');
}

$types = shift_types();
$depts = q('SELECT d.*, (SELECT COUNT(*) FROM staff s WHERE s.department_id = d.id) n FROM departments d ORDER BY d.id')->fetchAll();
$pageTitle = 'Settings';
require __DIR__ . '/includes/header.php';
?>
<h1>Settings</h1>

<section class="card">
  <h2>Shifts</h2>
  <p class="muted small">"Min staff" is how many people each shift needs every day. The checks and the auto-fill both use it. Codes marked as duty count towards hours.</p>
  <?php foreach (array_merge(array_keys($types), ['new']) as $fid): ?>
    <form method="post" id="sf-<?= e($fid) ?>"><?= csrf_field() ?></form>
  <?php endforeach; ?>
  <div class="table-scroll">
  <table class="table">
    <thead><tr><th>Code</th><th>Name</th><th>Starts</th><th>Ends</th><th>Hours</th><th>Duty?</th><th>Min staff</th><th>Colour</th><th>Order</th><th></th></tr></thead>
    <tbody>
    <?php foreach (array_merge($types, ['' => ['code' => '', 'name' => '', 'start_time' => '', 'end_time' => '', 'hours' => '', 'is_duty' => 1, 'min_staff' => 0, 'color' => '#00897b', 'sort_order' => count($types) + 1]]) as $st): $new = $st['code'] === ''; ?>
      <tr>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" name="code" value="<?= e($st['code']) ?>" maxlength="3" class="w-xs" <?= $new ? 'placeholder="New"' : 'readonly' ?> required></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" name="name" value="<?= e($st['name']) ?>" class="w-md"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="time" name="start_time" value="<?= e(substr((string)$st['start_time'], 0, 5)) ?>"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="time" name="end_time" value="<?= e(substr((string)$st['end_time'], 0, 5)) ?>"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="number" step="0.25" min="0" name="hours" value="<?= e($st['hours']) ?>" class="w-xs"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="checkbox" name="is_duty" value="1" <?= $st['is_duty'] ? 'checked' : '' ?>></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="number" min="0" name="min_staff" value="<?= (int)$st['min_staff'] ?>" class="w-xs"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="color" name="color" value="<?= e($st['color']) ?>"></td>
        <td><input form="sf-<?= e($st['code'] ?: 'new') ?>" type="number" name="sort_order" value="<?= (int)$st['sort_order'] ?>" class="w-xs"></td>
        <td class="actions">
          <button form="sf-<?= e($st['code'] ?: 'new') ?>" name="action" value="shift_save" class="btn btn-primary btn-sm"><?= $new ? 'Add' : 'Save' ?></button>
          <?php if (!$new && !in_array($st['code'], ['X', 'L'], true)): ?>
            <button form="sf-<?= e($st['code']) ?>" name="action" value="shift_delete" class="btn btn-danger-light btn-sm" onclick="return confirm('Delete shift <?= e($st['code']) ?>?')">Delete</button>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <h2>Departments / units</h2>
    <table class="table compact">
      <?php foreach ($depts as $d): ?>
        <tr><td>
          <form method="post" class="inline-form"><?= csrf_field() ?><input type="hidden" name="id" value="<?= $d['id'] ?>">
            <input name="name" value="<?= e($d['name']) ?>" required>
            <button name="action" value="dept_rename" class="btn btn-light btn-sm">Rename</button>
            <?php if (!$d['n']): ?><button name="action" value="dept_delete" class="btn btn-danger-light btn-sm" onclick="return confirm('Delete this department?')">Delete</button><?php endif; ?>
          </form></td><td class="muted small nowrap"><?= (int)$d['n'] ?> staff</td></tr>
      <?php endforeach; ?>
    </table>
    <form method="post" class="inline-form"><?= csrf_field() ?><input name="name" placeholder="New department, e.g. Child Welfare Clinic" required>
      <button name="action" value="dept_add" class="btn btn-primary btn-sm">Add</button></form>
  </section>

  <form method="post" class="card">
    <h2>Facility and roster rules</h2>
    <?= csrf_field() ?><input type="hidden" name="action" value="rules">
    <label>Facility name <input name="facility_name" value="<?= e(setting('facility_name')) ?>"></label>
    <label>Location <input name="facility_location" value="<?= e(setting('facility_location')) ?>"></label>
    <label>Most duty days in a row <input type="number" min="1" max="14" name="max_consecutive_days" value="<?= e(setting('max_consecutive_days', '6')) ?>"></label>
    <div class="row-2">
      <label>Nights per block <input type="number" min="1" max="7" name="night_block_length" value="<?= e(setting('night_block_length', '3')) ?>"></label>
      <label>Rest days after nights <input type="number" min="1" max="7" name="rest_days_after_nights" value="<?= e(setting('rest_days_after_nights', '2')) ?>"></label>
    </div>
    <button class="btn btn-primary">Save</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php';
