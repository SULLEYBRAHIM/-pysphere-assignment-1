<?php
// Print layout modelled on the paper duty roster sheet
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
[$y, $m] = requested_month();
$deptId = (int)($_GET['department'] ?? 1);
$dept = q('SELECT * FROM departments WHERE id = ?', [$deptId])->fetch();
if (!$dept) { exit('Unknown department'); }
$rm = roster_month($y, $m, $deptId);
if (!is_admin() && ($rm['status'] ?? '') !== 'published') { exit('This roster has not been published yet.'); }

$types = shift_types();
$staff = dept_staff($deptId);
$grid  = load_grid($staff, $y, $m);
$days  = days_in_month($y, $m);
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Duty roster <?= month_name($m) ?> <?= $y ?> · <?= e($dept['name']) ?></title>
<link rel="stylesheet" href="assets/css/print.css">
</head>
<body>
<div class="toolbar"><button onclick="window.print()">Print</button> <a href="roster.php?<?= http_build_query(['year' => $y, 'month' => $m, 'department' => $deptId]) ?>">Back to roster</a></div>
<div class="sheet">
  <h1><?= e(strtoupper(month_name($m))) ?></h1>
  <h2>DUTY ROSTER</h2>
  <table class="meta">
    <tr><th>DEPARTMENT</th><td><?= e(strtoupper($dept['name'] === setting('facility_name') ? $dept['name'] : setting('facility_name') . ' – ' . $dept['name'])) ?></td></tr>
    <tr><th>MONTH</th><td><?= e(strtoupper(month_name($m))) ?> <?= $y ?></td></tr>
  </table>
  <table class="grid">
    <thead>
      <tr><th class="name" rowspan="2">NAME</th><th class="rank" rowspan="2">RANK</th>
        <?php for ($d = 1; $d <= $days; $d++): $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
          <th class="<?= $wd === 7 ? 'wk' : '' ?>"><?= $d ?></th><?php endfor; ?></tr>
      <tr><?php for ($d = 1; $d <= $days; $d++): $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
          <th class="dow<?= $wd === 7 ? ' wk' : '' ?>"><?= ['', 'M', 'T', 'W', 'TH', 'F', '·', '·'][$wd] ?></th><?php endfor; ?></tr>
    </thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr><td class="name"><?= e(strtoupper($s['full_name'])) ?></td><td class="rank"><?= e($s['rank_title'] ?? '') ?></td>
        <?php for ($d = 1; $d <= $days; $d++): $c = $grid[$s['id']][$d] ?? ''; $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
          <td class="c-<?= e($c) ?><?= $wd === 7 ? ' wk' : '' ?>"><?= e($c) ?></td><?php endfor; ?></tr>
    <?php endforeach; ?>
    <?php for ($i = count($staff); $i < 14; $i++): ?><tr><td class="name">&nbsp;</td><td></td><?php for ($d = 1; $d <= $days; $d++): ?><td></td><?php endfor; ?></tr><?php endfor; ?>
    </tbody>
  </table>
  <div class="foot">
    <div class="legend">
      <?php foreach ($types as $code => $st): ?>
        <div><?= e(strtoupper($st['name'])) ?> (<?= e($code) ?>)<?= $st['start_time'] ? ' ' . fmt_time($st['start_time']) . ' – ' . fmt_time($st['end_time']) : '' ?></div>
      <?php endforeach; ?>
    </div>
    <div class="sign">
      <div class="line"><?= ($rm['status'] ?? '') === 'published' ? e($rm['approved_by']) : '&nbsp;' ?></div>
      HEAD OF DEPARTMENT SIGNATURE
      <?php if (($rm['status'] ?? '') === 'published'): ?><div class="small">Approved <?= date('j M Y', strtotime($rm['published_at'])) ?></div><?php endif; ?>
    </div>
  </div>
</div>
</body>
</html>
