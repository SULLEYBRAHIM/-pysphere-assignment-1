<?php
// CSV download of a month (opens in Excel)
require __DIR__ . '/includes/bootstrap.php';
require_login();
[$y, $m] = requested_month();
$deptId = (int)($_GET['department'] ?? 1);
$dept = q('SELECT name FROM departments WHERE id = ?', [$deptId])->fetchColumn();
if (!$dept) { exit('Unknown department'); }
$rm = roster_month($y, $m, $deptId);
if (!is_admin() && ($rm['status'] ?? '') !== 'published') { exit('This roster has not been published yet.'); }

$types = shift_types();
$staff = dept_staff($deptId);
$grid  = load_grid($staff, $y, $m);
$days  = days_in_month($y, $m);

$file = sprintf('duty-roster-%s-%04d-%02d.csv', preg_replace('/[^a-z0-9]+/i', '-', strtolower($dept)), $y, $m);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $file . '"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // so Excel reads UTF-8
fputcsv($out, [setting('facility_name') . ' duty roster', $dept, month_name($m) . " $y"]);
$head = ['Name', 'Rank'];
for ($d = 1; $d <= $days; $d++) { $head[] = $d . ' ' . date('D', mktime(0, 0, 0, $m, $d, $y)); }
foreach ($types as $code => $st) { $head[] = $st['name'] . " ($code)"; }
$head[] = 'Hours';
fputcsv($out, $head);
foreach ($staff as $s) {
    $row = [$s['full_name'], $s['rank_title']];
    for ($d = 1; $d <= $days; $d++) { $row[] = $grid[$s['id']][$d] ?? ''; }
    $t = staff_totals($grid[$s['id']]);
    foreach ($types as $code => $st) { $row[] = $t[$code]; }
    $row[] = $t['hours'];
    fputcsv($out, $row);
}
fputcsv($out, []);
foreach ($types as $code => $st) {
    fputcsv($out, [$code, $st['name'], $st['start_time'] ? fmt_time($st['start_time']) . ' - ' . fmt_time($st['end_time']) : '']);
}
fclose($out);
