<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$types = shift_types();

function on_duty(string $date): array
{
    $rows = q("SELECT r.shift_code, s.full_name, s.rank_title, d.name dept
                 FROM roster_entries r
                 JOIN staff s ON s.id = r.staff_id
                 JOIN departments d ON d.id = s.department_id
                WHERE r.duty_date = ? AND s.status = 'active'
                ORDER BY s.sort_order, s.full_name", [$date])->fetchAll();
    $out = [];
    foreach ($rows as $r) { $out[$r['shift_code']][] = $r; }
    return $out;
}

$today    = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$duty     = ['Today' => [$today, on_duty($today)], 'Tomorrow' => [$tomorrow, on_duty($tomorrow)]];

$staffCount   = (int)q("SELECT COUNT(*) FROM staff WHERE status = 'active'")->fetchColumn();
$pendingLeave = (int)q("SELECT COUNT(*) FROM leave_requests WHERE status = 'pending'")->fetchColumn();
$onLeaveToday = q("SELECT s.full_name, l.leave_type, l.end_date FROM leave_requests l JOIN staff s ON s.id = l.staff_id
                    WHERE l.status = 'approved' AND ? BETWEEN l.start_date AND l.end_date ORDER BY s.full_name", [$today])->fetchAll();

$y = (int)date('Y'); $m = (int)date('n');
$problems = 0;
$monthsMissing = [];
foreach (departments() as $d) {
    $st = dept_staff((int)$d['id']);
    if (!$st) { continue; }
    $grid = load_grid($st, $y, $m);
    $problems += count(array_filter(roster_warnings($st, $grid, $y, $m), fn($w) => $w['level'] === 'error'));
    if (!roster_month($y, $m, (int)$d['id'])) { $monthsMissing[] = $d; }
}

$mine = [];
if ($u['staff_id']) {
    $mine = q('SELECT duty_date, shift_code FROM roster_entries WHERE staff_id = ? AND duty_date BETWEEN ? AND ? ORDER BY duty_date',
              [$u['staff_id'], $today, date('Y-m-d', strtotime('+6 days'))])->fetchAll();
}

$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1>Good <?= (int)date('G') < 12 ? 'morning' : ((int)date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $u['full_name'] ?? $u['username'])[0]) ?></h1>
  <p class="muted"><?= date('l j F Y') ?></p>
</div>

<div class="stats">
  <div class="stat"><span><?= $staffCount ?></span>active staff</div>
  <div class="stat"><span><?= count($onLeaveToday) ?></span>on leave today</div>
  <a class="stat<?= $pendingLeave ? ' stat-alert' : '' ?>" href="leave.php"><span><?= $pendingLeave ?></span>leave requests waiting</a>
  <a class="stat<?= $problems ? ' stat-alert' : '' ?>" href="roster.php"><span><?= $problems ?></span>roster problems in <?= date('F') ?></a>
</div>

<?php if (is_admin() && $monthsMissing): ?>
  <div class="alert alert-warning">
    No <?= date('F') ?> roster has been started for <?= e(implode(', ', array_column($monthsMissing, 'name'))) ?>.
    <a href="roster.php?department=<?= (int)$monthsMissing[0]['id'] ?>">Open the roster</a> and use <em>Auto-fill</em> to draft one.
  </div>
<?php endif; ?>

<div class="grid-2">
<?php foreach ($duty as $label => [$date, $byShift]): ?>
  <section class="card">
    <h2><?= $label ?> <small class="muted"><?= date('D j M', strtotime($date)) ?></small></h2>
    <?php $any = false; foreach ($types as $code => $st): if (!$st['is_duty']) continue; $list = $byShift[$code] ?? []; $any = $any || $list; ?>
      <div class="shift-block">
        <div class="shift-title"><?= shift_badge($code) ?> <?= e($st['name']) ?>
          <small class="muted"><?= fmt_time($st['start_time']) ?>–<?= fmt_time($st['end_time']) ?></small>
          <?php if (count($list) < $st['min_staff']): ?><span class="pill pill-red">short by <?= $st['min_staff'] - count($list) ?></span><?php endif; ?>
        </div>
        <?php if ($list): ?>
          <ul class="names"><?php foreach ($list as $p): ?><li><?= e($p['full_name']) ?><?php if ($p['rank_title']): ?> <small class="muted"><?= e($p['rank_title']) ?></small><?php endif; ?></li><?php endforeach; ?></ul>
        <?php else: ?><p class="muted small">Nobody rostered.</p><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </section>
<?php endforeach; ?>
</div>

<div class="grid-2">
  <?php if ($u['staff_id']): ?>
  <section class="card">
    <h2>My next 7 days</h2>
    <?php if (!$mine): ?><p class="muted">No shifts entered yet.</p><?php else: ?>
    <table class="table compact">
      <?php foreach ($mine as $r): $st = $types[$r['shift_code']] ?? null; ?>
        <tr><td><?= date('D j M', strtotime($r['duty_date'])) ?></td><td><?= shift_badge($r['shift_code']) ?> <?= e($st['name'] ?? '') ?></td>
            <td class="muted"><?= $st && $st['start_time'] ? fmt_time($st['start_time']) . '–' . fmt_time($st['end_time']) : '' ?></td></tr>
      <?php endforeach; ?>
    </table>
    <?php endif; ?>
    <a href="my_roster.php" class="btn btn-light">See my month</a>
  </section>
  <?php endif; ?>
  <section class="card">
    <h2>On leave today</h2>
    <?php if (!$onLeaveToday): ?><p class="muted">Nobody.</p><?php else: ?>
      <ul class="names"><?php foreach ($onLeaveToday as $l): ?>
        <li><?= e($l['full_name']) ?> <small class="muted"><?= e($l['leave_type']) ?> leave until <?= date('j M', strtotime($l['end_date'])) ?></small></li>
      <?php endforeach; ?></ul>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php';
