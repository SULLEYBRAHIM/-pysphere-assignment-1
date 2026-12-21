<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
[$y, $m] = requested_month();
$depts  = departments();
$deptId = (int)($_GET['department'] ?? ($u['department_id'] ?? $depts[0]['id'] ?? 1));
if (!in_array($deptId, array_map('intval', array_column($depts, 'id')), true)) { $deptId = (int)$depts[0]['id']; }
$qs = http_build_query(['year' => $y, 'month' => $m, 'department' => $deptId]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_admin();
    check_csrf();
    $action = $_POST['action'] ?? '';
    $label  = month_name($m) . " $y";
    if ($action === 'autofill' || $action === 'regenerate') {
        $res = generate_roster($y, $m, $deptId, $action === 'regenerate');
        audit('roster_generate', "$label dept $deptId ($action): {$res['written']} cells");
        flash('success', "Draft written: {$res['written']} cells changed for {$res['staff']} staff. Check the warnings below before publishing.");
    } elseif ($action === 'clear') {
        $ids = array_column(dept_staff($deptId, false), 'id');
        if ($ids) {
            $in = implode(',', array_fill(0, count($ids), '?'));
            q("DELETE FROM roster_entries WHERE staff_id IN ($in) AND duty_date BETWEEN ? AND ? AND shift_code <> 'L'",
              array_merge($ids, [ymd($y, $m, 1), ymd($y, $m, days_in_month($y, $m))]));
        }
        audit('roster_clear', "$label dept $deptId");
        flash('success', "Cleared $label. Leave days were kept.");
    } elseif ($action === 'publish') {
        $by = trim($_POST['approved_by'] ?? '') ?: ($u['full_name'] ?? $u['username']);
        ensure_roster_month($y, $m, $deptId);
        q("UPDATE roster_months SET status = 'published', approved_by = ?, published_at = NOW() WHERE year = ? AND month = ? AND department_id = ?",
          [$by, $y, $m, $deptId]);
        audit('roster_publish', "$label dept $deptId by $by");
        flash('success', "$label roster published. Staff can now see it.");
    } elseif ($action === 'unpublish') {
        q("UPDATE roster_months SET status = 'draft' WHERE year = ? AND month = ? AND department_id = ?", [$y, $m, $deptId]);
        audit('roster_unpublish', "$label dept $deptId");
        flash('warning', "$label roster moved back to draft. Staff cannot see it until you publish again.");
    } elseif ($action === 'copy_previous') {
        // Copy the previous month's pattern by weekday position (same weekday, same week number)
        $py = $m === 1 ? $y - 1 : $y; $pm = $m === 1 ? 12 : $m - 1;
        $staff = dept_staff($deptId);
        $prev  = load_grid($staff, $py, $pm);
        $cur   = load_grid($staff, $y, $m);
        $n = 0;
        $pdays = days_in_month($py, $pm);
        for ($d = 1; $d <= days_in_month($y, $m); $d++) {
            $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y));
            // find the day in the previous month 4 or 5 weeks earlier that falls on the same weekday
            $src = $d + $pdays - 28;
            while ($src > $pdays) { $src -= 7; }
            while ((int)date('N', mktime(0, 0, 0, $pm, $src, $py)) !== $wd) { $src--; }
            foreach ($staff as $s) {
                $code = $prev[$s['id']][$src] ?? null;
                if ($code && $code !== 'L' && !isset($cur[$s['id']][$d])) {
                    set_entry((int)$s['id'], ymd($y, $m, $d), $code);
                    $n++;
                }
            }
        }
        ensure_roster_month($y, $m, $deptId);
        audit('roster_copy', "$label dept $deptId from previous month: $n cells");
        flash('success', "Copied $n cells from " . month_name($pm) . " into empty days.");
    }
    redirect("roster.php?$qs");
}

$types  = shift_types();
$staff  = dept_staff($deptId);
$grid   = load_grid($staff, $y, $m);
$days   = days_in_month($y, $m);
$rm     = roster_month($y, $m, $deptId);
$leave  = leave_map(array_column($staff, 'id'), $y, $m);
$admin  = is_admin();
$published = ($rm['status'] ?? '') === 'published';
$hidden = !$admin && !$published;
$warnings = $admin ? roster_warnings($staff, $grid, $y, $m) : [];
$prevLink = http_build_query(['year' => $m === 1 ? $y - 1 : $y, 'month' => $m === 1 ? 12 : $m - 1, 'department' => $deptId]);
$nextLink = http_build_query(['year' => $m === 12 ? $y + 1 : $y, 'month' => $m === 12 ? 1 : $m + 1, 'department' => $deptId]);
$todayDay = (date('Y-n') === "$y-$m") ? (int)date('j') : 0;

$pageTitle = 'Duty roster ' . month_name($m) . " $y";
$wide = true;
$scripts = $admin ? ['assets/js/roster.js'] : [];
require __DIR__ . '/includes/header.php';
?>
<div class="page-head roster-head">
  <div>
    <h1>Duty roster · <?= month_name($m) ?> <?= $y ?></h1>
    <p class="muted">
      <?= e(setting('facility_name')) ?>
      · <?php if ($published): ?><span class="pill pill-green">Published</span> approved by <?= e($rm['approved_by']) ?> on <?= date('j M Y', strtotime($rm['published_at'])) ?>
        <?php else: ?><span class="pill pill-amber">Draft</span><?php endif; ?>
    </p>
  </div>
  <form class="toolbar" method="get">
    <a class="btn btn-light" href="?<?= $prevLink ?>" title="Previous month">&larr;</a>
    <select name="month"><?php for ($i = 1; $i <= 12; $i++): ?><option value="<?= $i ?>" <?= $i === $m ? 'selected' : '' ?>><?= month_name($i) ?></option><?php endfor; ?></select>
    <input type="number" name="year" value="<?= $y ?>" min="2000" max="2100" class="year-input">
    <select name="department"><?php foreach ($depts as $d): ?><option value="<?= $d['id'] ?>" <?= (int)$d['id'] === $deptId ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?></select>
    <button class="btn btn-light">Go</button>
    <a class="btn btn-light" href="?<?= $nextLink ?>" title="Next month">&rarr;</a>
  </form>
</div>

<?php if ($hidden): ?>
  <div class="card"><p>The <?= month_name($m) ?> <?= $y ?> roster has not been published yet. Check back once the in-charge has approved it.</p></div>
<?php else: ?>

<?php if ($admin): ?>
<div class="card roster-actions no-print">
  <div class="palette" id="palette">
    <span class="muted small">Click a cell, then a code (or type it). Shift-click to select a run of days, Ctrl-click to add cells.</span>
    <div class="palette-buttons">
      <?php foreach ($types as $code => $st): ?>
        <button type="button" class="code-btn" data-code="<?= e($code) ?>" style="--c:<?= e($st['color']) ?>"><b><?= e($code) ?></b> <?= e($st['name']) ?></button>
      <?php endforeach; ?>
      <button type="button" class="code-btn" data-code="" style="--c:#777"><b>⌫</b> Clear</button>
    </div>
  </div>
  <form method="post" class="action-forms" onsubmit="return confirmAction(event)">
    <?= csrf_field() ?>
    <button name="action" value="autofill" class="btn btn-primary" data-confirm="Fill the empty cells of this month with a draft? Cells you have already entered stay as they are.">Auto-fill empty days</button>
    <button name="action" value="regenerate" class="btn btn-light" data-confirm="Replace EVERY cell this month (except leave) with a new draft?">Regenerate all</button>
    <button name="action" value="copy_previous" class="btn btn-light" data-confirm="Copy last month's pattern into the empty days of this month?">Copy last month</button>
    <button name="action" value="clear" class="btn btn-danger-light" data-confirm="Clear every cell this month except leave days?">Clear month</button>
    <span class="spacer"></span>
    <?php if ($published): ?>
      <button name="action" value="unpublish" class="btn btn-light" data-confirm="Move this roster back to draft? Staff will stop seeing it.">Back to draft</button>
    <?php else: ?>
      <input name="approved_by" placeholder="Approved by (HOD name)" value="<?= e($u['full_name'] ?? '') ?>" class="approver">
      <button name="action" value="publish" class="btn btn-success" data-confirm="Publish this roster so all staff can see it?">Publish</button>
    <?php endif; ?>
  </form>
</div>
<?php endif; ?>

<div class="roster-links no-print">
  <a class="btn btn-light" href="roster_print.php?<?= $qs ?>" target="_blank">Print view</a>
  <a class="btn btn-light" href="export.php?<?= $qs ?>">Download CSV (Excel)</a>
  <span class="legend">
    <?php foreach ($types as $code => $st): ?><span><?= shift_badge($code) ?> <?= e($st['name']) ?><?= $st['start_time'] ? ' ' . fmt_time($st['start_time']) . '–' . fmt_time($st['end_time']) : '' ?></span><?php endforeach; ?>
  </span>
</div>

<?php if (!$staff): ?>
  <div class="card"><p>No active staff in this department. <?php if ($admin): ?><a href="staff.php">Add staff</a> first.<?php endif; ?></p></div>
<?php else: ?>
<div class="roster-scroll">
<table class="roster<?= $admin ? ' editable' : '' ?>" id="roster" data-year="<?= $y ?>" data-month="<?= $m ?>">
  <thead>
    <tr>
      <th class="sticky name-col" rowspan="2">Name</th>
      <th class="sticky rank-col" rowspan="2">Rank</th>
      <?php for ($d = 1; $d <= $days; $d++): $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
        <th class="day<?= $wd >= 6 ? ' weekend' : '' ?><?= $wd === 7 ? ' week-end-col' : '' ?><?= $d === $todayDay ? ' today' : '' ?>"><?= $d ?></th>
      <?php endfor; ?>
      <?php foreach ($types as $code => $st): ?><th class="tot" rowspan="2"><?= e($code) ?></th><?php endforeach; ?>
      <th class="tot" rowspan="2">Hrs</th>
    </tr>
    <tr>
      <?php for ($d = 1; $d <= $days; $d++): $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
        <th class="dow<?= $wd >= 6 ? ' weekend' : '' ?><?= $wd === 7 ? ' week-end-col' : '' ?><?= $d === $todayDay ? ' today' : '' ?>"><?= ['', 'M', 'T', 'W', 'Th', 'F', 'Sa', 'Su'][$wd] ?></th>
      <?php endfor; ?>
    </tr>
  </thead>
  <tbody>
  <?php foreach ($staff as $s): $row = $grid[$s['id']]; $tot = staff_totals($row); ?>
    <tr data-staff="<?= $s['id'] ?>">
      <th class="sticky name-col"><a href="my_roster.php?staff_id=<?= $s['id'] ?>&year=<?= $y ?>&month=<?= $m ?>"><?= e($s['full_name']) ?></a></th>
      <td class="sticky rank-col"><?= e($s['rank_title'] ?? '') ?></td>
      <?php for ($d = 1; $d <= $days; $d++):
        $code = $row[$d] ?? '';
        $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y));
        $color = $code !== '' ? ($types[$code]['color'] ?? '#999') : '';
      ?>
        <td class="cell<?= $wd >= 6 ? ' weekend' : '' ?><?= $wd === 7 ? ' week-end-col' : '' ?><?= $d === $todayDay ? ' today' : '' ?><?= isset($leave[$s['id']][$d]) ? ' on-leave' : '' ?>"
            data-day="<?= $d ?>" data-code="<?= e($code) ?>" <?= $admin ? 'tabindex="0"' : '' ?>
            <?= isset($leave[$s['id']][$d]) ? 'title="Approved ' . e($leave[$s['id']][$d]) . ' leave"' : '' ?>><span style="<?= $color ? '--c:' . e($color) : '' ?>"><?= e($code) ?></span></td>
      <?php endfor; ?>
      <?php foreach ($types as $code => $st): ?><td class="tot" data-tot="<?= e($code) ?>"><?= $tot[$code] ?></td><?php endforeach; ?>
      <td class="tot" data-tot="hours"><?= rtrim(rtrim(number_format($tot['hours'], 1), '0'), '.') ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot>
  <?php foreach ($types as $code => $st): if (!$st['is_duty']) continue; ?>
    <tr class="coverage" data-cover="<?= e($code) ?>" data-min="<?= (int)$st['min_staff'] ?>">
      <th class="sticky name-col" colspan="2"><?= e($st['name']) ?> on duty <small class="muted">(min <?= (int)$st['min_staff'] ?>)</small></th>
      <?php for ($d = 1; $d <= $days; $d++):
        $n = 0; foreach ($grid as $r) { if (($r[$d] ?? '') === $code) { $n++; } }
        $wd = (int)date('N', mktime(0, 0, 0, $m, $d, $y)); ?>
        <td class="<?= $n < $st['min_staff'] ? 'short' : '' ?><?= $wd === 7 ? ' week-end-col' : '' ?>" data-day="<?= $d ?>"><?= $n ?></td>
      <?php endfor; ?>
      <td colspan="<?= count($types) + 1 ?>"></td>
    </tr>
  <?php endforeach; ?>
  </tfoot>
</table>
</div>
<script>window.SHIFT_HOURS = <?= json_encode(array_map(fn($t) => (float)$t['hours'], $types)) ?>;</script>
<div id="save-status" class="save-status no-print" aria-live="polite"></div>
<?php endif; ?>

<?php if ($admin): ?>
<section class="card warnings no-print">
  <h2>Checks <small class="muted">(reload the page to re-run after edits)</small></h2>
  <?php if (!$warnings): ?>
    <p class="ok">No problems found: every shift has its minimum staff, nobody goes from night straight to day duty, and no one works past the limit.</p>
  <?php else:
    $byLevel = ['error' => [], 'warning' => [], 'info' => []];
    foreach ($warnings as $w) { $byLevel[$w['level']][] = $w['msg']; } ?>
    <?php foreach (['error' => 'Must fix', 'warning' => 'Worth a look', 'info' => 'Notes'] as $lvl => $title): if (!$byLevel[$lvl]) continue; ?>
      <details <?= $lvl !== 'info' ? 'open' : '' ?>>
        <summary class="lvl-<?= $lvl ?>"><?= $title ?> (<?= count($byLevel[$lvl]) ?>)</summary>
        <ul><?php foreach (array_slice($byLevel[$lvl], 0, 60) as $msg): ?><li><?= e($msg) ?></li><?php endforeach; ?>
          <?php if (count($byLevel[$lvl]) > 60): ?><li class="muted">…and <?= count($byLevel[$lvl]) - 60 ?> more</li><?php endif; ?></ul>
      </details>
    <?php endforeach; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php';
