<?php
// One person's month as a calendar. Staff see their own; the in-charge can open anyone's.
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
[$y, $m] = requested_month();
$staffId = is_admin() ? (int)($_GET['staff_id'] ?? $u['staff_id'] ?? 0) : (int)$u['staff_id'];
$person = $staffId ? q('SELECT s.*, d.name dept FROM staff s JOIN departments d ON d.id = s.department_id WHERE s.id = ?', [$staffId])->fetch() : null;

$pageTitle = 'Shifts';
require __DIR__ . '/includes/header.php';

if (!$person):
    if (is_admin()):
        $all = q("SELECT id, full_name FROM staff WHERE status = 'active' ORDER BY full_name")->fetchAll(); ?>
        <h1>Staff shifts</h1>
        <form method="get" class="card toolbar">
          <select name="staff_id"><?php foreach ($all as $s): ?><option value="<?= $s['id'] ?>"><?= e($s['full_name']) ?></option><?php endforeach; ?></select>
          <button class="btn btn-primary">Open</button>
        </form>
    <?php else: ?>
        <div class="card"><p>Your login is not linked to a staff record yet. Ask the in-charge to link it under Users.</p></div>
    <?php endif;
    require __DIR__ . '/includes/footer.php';
    exit;
endif;

$rm = roster_month($y, $m, (int)$person['department_id']);
$visible = is_admin() || ($rm['status'] ?? '') === 'published';
$types = shift_types();
$grid = $visible ? load_grid([$person], $y, $m)[$person['id']] : [];
$tot = staff_totals($grid);
$days = days_in_month($y, $m);
$firstWd = (int)date('N', mktime(0, 0, 0, $m, 1, $y));
$base = is_admin() ? ['staff_id' => $person['id']] : [];
$prev = http_build_query($base + ['year' => $m === 1 ? $y - 1 : $y, 'month' => $m === 1 ? 12 : $m - 1]);
$next = http_build_query($base + ['year' => $m === 12 ? $y + 1 : $y, 'month' => $m === 12 ? 1 : $m + 1]);
?>
<div class="page-head">
  <div>
    <h1><?= e($person['full_name']) ?></h1>
    <p class="muted"><?= e($person['rank_title'] ?: 'No rank entered') ?> · <?= e($person['dept']) ?></p>
  </div>
  <div class="toolbar">
    <a class="btn btn-light" href="?<?= $prev ?>">&larr;</a>
    <strong class="month-label"><?= month_name($m) ?> <?= $y ?></strong>
    <a class="btn btn-light" href="?<?= $next ?>">&rarr;</a>
  </div>
</div>

<?php if (!$visible): ?>
  <div class="card"><p>The <?= month_name($m) ?> roster has not been published yet.</p></div>
<?php else: ?>
<div class="stats">
  <?php foreach ($types as $code => $st): ?><div class="stat"><span style="color:<?= e($st['color']) ?>"><?= $tot[$code] ?></span><?= e($st['name']) ?></div><?php endforeach; ?>
  <div class="stat"><span><?= rtrim(rtrim(number_format($tot['hours'], 1), '0'), '.') ?></span>hours</div>
</div>
<div class="calendar">
  <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $dn): ?><div class="cal-head"><?= $dn ?></div><?php endforeach; ?>
  <?php for ($i = 1; $i < $firstWd; $i++): ?><div class="cal-day blank"></div><?php endfor; ?>
  <?php for ($d = 1; $d <= $days; $d++): $c = $grid[$d] ?? null; $st = $c ? ($types[$c] ?? null) : null;
        $isToday = date('Y-m-d') === ymd($y, $m, $d); ?>
    <div class="cal-day<?= $isToday ? ' today' : '' ?>" style="<?= $st ? '--c:' . e($st['color']) : '' ?>">
      <span class="num"><?= $d ?></span>
      <?php if ($st): ?>
        <span class="cal-code"><?= e($c) ?></span>
        <span class="cal-name"><?= e($st['name']) ?></span>
        <?php if ($st['start_time']): ?><span class="cal-time"><?= fmt_time($st['start_time']) ?>–<?= fmt_time($st['end_time']) ?></span><?php endif; ?>
      <?php endif; ?>
    </div>
  <?php endfor; ?>
</div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
