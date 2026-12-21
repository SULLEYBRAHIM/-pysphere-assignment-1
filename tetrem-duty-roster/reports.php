<?php
// Monthly workload per staff member: shift counts, hours, nights and weekends worked
require __DIR__ . '/includes/bootstrap.php';
require_admin();
[$y, $m] = requested_month();
$depts  = departments();
$deptId = (int)($_GET['department'] ?? $depts[0]['id']);
$types  = shift_types();
$staff  = dept_staff($deptId);
$grid   = load_grid($staff, $y, $m);
$days   = days_in_month($y, $m);

$rows = [];
foreach ($staff as $s) {
    $t = staff_totals($grid[$s['id']]);
    $weekend = 0;
    foreach ($grid[$s['id']] as $d => $code) {
        if (!empty($types[$code]['is_duty']) && (int)date('N', mktime(0, 0, 0, $m, $d, $y)) >= 6) { $weekend++; }
    }
    $rows[] = ['s' => $s, 't' => $t, 'weekend' => $weekend];
}
$maxHours = max(1, ...array_map(fn($r) => $r['t']['hours'], $rows ?: [['t' => ['hours' => 1]]]));
$avgHours = $rows ? array_sum(array_map(fn($r) => $r['t']['hours'], $rows)) / count($rows) : 0;

$log = q('SELECT a.*, u.username FROM audit_log a LEFT JOIN users u ON u.id = a.user_id ORDER BY a.id DESC LIMIT 40')->fetchAll();

$pageTitle = 'Reports';
require __DIR__ . '/includes/header.php';
?>
<div class="page-head">
  <h1>Workload · <?= month_name($m) ?> <?= $y ?></h1>
  <form class="toolbar" method="get">
    <select name="month"><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $i === $m ? 'selected' : '' ?>><?= month_name($i) ?></option><?php endfor; ?></select>
    <input type="number" name="year" value="<?= $y ?>" class="year-input">
    <select name="department"><?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$d['id'] === $deptId ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-light">Show</button>
  </form>
</div>
<section class="card">
  <p class="muted small">Average <?= number_format($avgHours, 1) ?> hours per person over <?= $days ?> days. Bars more than 15% above the average are shown in red.</p>
  <table class="table">
    <thead><tr><th>Name</th><?php foreach ($types as $code => $st): ?><th class="num"><?= e($st['name']) ?></th><?php endforeach; ?><th class="num">Weekend duties</th><th class="num">Hours</th><th style="width:30%"></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $over = $avgHours > 0 && $r['t']['hours'] > $avgHours * 1.15; ?>
      <tr>
        <td><a href="my_roster.php?staff_id=<?= $r['s']['id'] ?>&year=<?= $y ?>&month=<?= $m ?>"><?= e($r['s']['full_name']) ?></a></td>
        <?php foreach ($types as $code => $st): ?><td class="num"><?= $r['t'][$code] ?></td><?php endforeach; ?>
        <td class="num"><?= $r['weekend'] ?></td>
        <td class="num"><strong><?= rtrim(rtrim(number_format($r['t']['hours'], 1), '0'), '.') ?></strong></td>
        <td><div class="bar"><span class="<?= $over ? 'over' : '' ?>" style="width:<?= round($r['t']['hours'] / $maxHours * 100) ?>%"></span></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <a class="btn btn-light" href="export.php?<?= http_build_query(['year' => $y, 'month' => $m, 'department' => $deptId]) ?>">Download CSV</a>
</section>

<section class="card">
  <h2>Recent activity</h2>
  <table class="table compact">
    <thead><tr><th>When</th><th>User</th><th>Action</th><th>Details</th></tr></thead>
    <tbody>
    <?php foreach ($log as $l): ?>
      <tr><td class="nowrap"><?= date('j M H:i', strtotime($l['created_at'] . ' UTC')) ?></td><td><?= e($l['username'] ?? '—') ?></td><td><?= e($l['action']) ?></td><td class="small"><?= e($l['details']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php require __DIR__ . '/includes/footer.php';
