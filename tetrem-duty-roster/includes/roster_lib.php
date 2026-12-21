<?php
/**
 * Roster logic: loading a month, checking it against the rules, and generating a draft.
 */

function days_in_month(int $y, int $m): int
{
    return (int)date('t', mktime(0, 0, 0, $m, 1, $y));
}

function ymd(int $y, int $m, int $d): string
{
    return sprintf('%04d-%02d-%02d', $y, $m, $d);
}

function dept_staff(int $deptId, bool $activeOnly = true): array
{
    $sql = 'SELECT * FROM staff WHERE department_id = ?' . ($activeOnly ? " AND status = 'active'" : '')
         . ' ORDER BY sort_order, full_name';
    return q($sql, [$deptId])->fetchAll();
}

/** Returns [staff_id][day] => code for one month. */
function load_grid(array $staff, int $y, int $m): array
{
    $grid = [];
    foreach ($staff as $s) { $grid[$s['id']] = []; }
    if (!$staff) { return $grid; }
    $ids = array_column($staff, 'id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $rows = q("SELECT staff_id, DAY(duty_date) d, shift_code FROM roster_entries
                WHERE staff_id IN ($in) AND duty_date BETWEEN ? AND ?",
              array_merge($ids, [ymd($y, $m, 1), ymd($y, $m, days_in_month($y, $m))]))->fetchAll();
    foreach ($rows as $r) {
        $grid[$r['staff_id']][(int)$r['d']] = $r['shift_code'];
    }
    return $grid;
}

/** Approved leave in the month: [staff_id][day] => leave_type */
function leave_map(array $staffIds, int $y, int $m): array
{
    $map = [];
    if (!$staffIds) { return $map; }
    $first = ymd($y, $m, 1);
    $last  = ymd($y, $m, days_in_month($y, $m));
    $in = implode(',', array_fill(0, count($staffIds), '?'));
    $rows = q("SELECT staff_id, leave_type, start_date, end_date FROM leave_requests
                WHERE status = 'approved' AND staff_id IN ($in) AND start_date <= ? AND end_date >= ?",
              array_merge($staffIds, [$last, $first]))->fetchAll();
    foreach ($rows as $r) {
        $from = max($r['start_date'], $first);
        $to   = min($r['end_date'], $last);
        for ($t = strtotime($from); $t <= strtotime($to); $t += 86400) {
            $map[$r['staff_id']][(int)date('j', $t)] = $r['leave_type'];
        }
    }
    return $map;
}

function roster_month(int $y, int $m, int $deptId): ?array
{
    return q('SELECT * FROM roster_months WHERE year = ? AND month = ? AND department_id = ?', [$y, $m, $deptId])->fetch() ?: null;
}

function ensure_roster_month(int $y, int $m, int $deptId): void
{
    q('INSERT IGNORE INTO roster_months (year, month, department_id) VALUES (?,?,?)', [$y, $m, $deptId]);
}

function set_entry(int $staffId, string $date, ?string $code): void
{
    if ($code === null || $code === '') {
        q('DELETE FROM roster_entries WHERE staff_id = ? AND duty_date = ?', [$staffId, $date]);
        return;
    }
    q('INSERT INTO roster_entries (staff_id, duty_date, shift_code, updated_by) VALUES (?,?,?,?)
       ON DUPLICATE KEY UPDATE shift_code = VALUES(shift_code), updated_by = VALUES(updated_by)',
      [$staffId, $date, $code, current_user()['id'] ?? null]);
}

/** Writes L over every day of an approved leave request. */
function apply_leave_to_roster(array $leave): int
{
    $n = 0;
    for ($t = strtotime($leave['start_date']); $t <= strtotime($leave['end_date']); $t += 86400) {
        set_entry((int)$leave['staff_id'], date('Y-m-d', $t), 'L');
        $n++;
    }
    return $n;
}

/** Removes L entries that came from a leave request that is no longer approved. */
function remove_leave_from_roster(array $leave): void
{
    q("DELETE FROM roster_entries WHERE staff_id = ? AND shift_code = 'L' AND duty_date BETWEEN ? AND ?",
      [$leave['staff_id'], $leave['start_date'], $leave['end_date']]);
}

/** Per-staff totals: counts by code plus hours. */
function staff_totals(array $row): array
{
    $types = shift_types();
    $t = ['hours' => 0.0, 'duty' => 0];
    foreach ($types as $code => $st) { $t[$code] = 0; }
    foreach ($row as $code) {
        if (!isset($types[$code])) { continue; }
        $t[$code]++;
        $t['hours'] += (float)$types[$code]['hours'];
        if ($types[$code]['is_duty']) { $t['duty']++; }
    }
    return $t;
}

/**
 * Checks a month against the rules. Returns a list of ['level' => 'error'|'warning'|'info', 'msg' => ...].
 */
function roster_warnings(array $staff, array $grid, int $y, int $m): array
{
    $types   = shift_types();
    $days    = days_in_month($y, $m);
    $maxRun  = (int)setting('max_consecutive_days', '6');
    $out     = [];
    $names   = array_column($staff, 'full_name', 'id');
    $leave   = leave_map(array_column($staff, 'id'), $y, $m);

    // Coverage per day
    for ($d = 1; $d <= $days; $d++) {
        $counts = [];
        foreach ($grid as $row) {
            if (isset($row[$d])) { $counts[$row[$d]] = ($counts[$row[$d]] ?? 0) + 1; }
        }
        foreach ($types as $code => $st) {
            if ($st['is_duty'] && $st['min_staff'] > 0 && ($counts[$code] ?? 0) < $st['min_staff']) {
                $out[] = ['level' => 'error', 'msg' => sprintf('%s: %s shift has %d of %d staff needed.',
                    date('D j M', mktime(0, 0, 0, $m, $d, $y)), $st['name'], $counts[$code] ?? 0, $st['min_staff'])];
            }
        }
    }

    // Per staff
    foreach ($grid as $sid => $row) {
        $run = 0;
        $blank = 0;
        for ($d = 1; $d <= $days; $d++) {
            $code = $row[$d] ?? null;
            if ($code === null) { $blank++; }
            $duty = $code !== null && !empty($types[$code]['is_duty']);
            $run = $duty ? $run + 1 : 0;
            if ($run === $maxRun + 1) {
                $out[] = ['level' => 'warning', 'msg' => sprintf('%s works more than %d days in a row (to %s).',
                    $names[$sid], $maxRun, date('j M', mktime(0, 0, 0, $m, $d, $y)))];
            }
            if ($code === 'N' && $d < $days && in_array($row[$d + 1] ?? '', ['M', 'A'], true)) {
                $out[] = ['level' => 'error', 'msg' => sprintf('%s goes from Night on the %s to %s on the %s with no rest.',
                    $names[$sid], ordinal($d), $types[$row[$d + 1]]['name'], ordinal($d + 1))];
            }
            if ($duty && isset($leave[$sid][$d])) {
                $out[] = ['level' => 'error', 'msg' => sprintf('%s is rostered on the %s but has approved %s leave.',
                    $names[$sid], ordinal($d), $leave[$sid][$d])];
            }
        }
        if ($blank > 0 && $blank < $days) {
            $out[] = ['level' => 'info', 'msg' => sprintf('%s has %d blank day(s).', $names[$sid], $blank)];
        } elseif ($blank === $days) {
            $out[] = ['level' => 'info', 'msg' => sprintf('%s has no entries this month.', $names[$sid])];
        }
    }
    return $out;
}

function ordinal(int $n): string
{
    $s = ['th', 'st', 'nd', 'rd'];
    $v = $n % 100;
    return $n . ($s[($v - 20) % 10] ?? $s[$v] ?? $s[0]);
}

/* ------------------------------------------------------------------
 * Draft generator
 * ------------------------------------------------------------------
 * Fills a month day by day:
 *  - approved leave becomes L
 *  - nights run in blocks (default 3) followed by compulsory rest days (default 2)
 *  - each shift gets at least its minimum staff, picking whoever has worked least
 *  - nobody works more than the consecutive-day limit or more than 5 days in any 7
 *  - spare staff go on Morning on weekdays, otherwise off
 */

function gen_state_new(): array
{
    return ['streak' => 0, 'nightRun' => 0, 'restOwed' => 0, 'nights' => 0, 'duty' => 0, 'last7' => []];
}

function gen_state_apply(array $st, ?string $code, array $types, int $blockLen, int $restDays): array
{
    $duty = $code !== null && !empty($types[$code]['is_duty']);
    if ($st['restOwed'] > 0 && !$duty) { $st['restOwed']--; }
    if ($code === 'N') {
        $st['nightRun']++;
        $st['nights']++;
        if ($st['nightRun'] >= $blockLen) { $st['restOwed'] = $restDays; }
    } elseif ($st['nightRun'] > 0) {
        $st['nightRun'] = 0;
    }
    $st['streak'] = $duty ? $st['streak'] + 1 : 0;
    if ($duty) { $st['duty']++; }
    $st['last7'][] = $duty ? 1 : 0;
    if (count($st['last7']) > 6) { array_shift($st['last7']); } // the 6 days before "today"
    return $st;
}

function generate_roster(int $y, int $m, int $deptId, bool $overwrite): array
{
    $types    = shift_types();
    $staff    = dept_staff($deptId);
    $ids      = array_column($staff, 'id');
    $days     = days_in_month($y, $m);
    $grid     = load_grid($staff, $y, $m);
    $leave    = leave_map($ids, $y, $m);
    $maxRun   = (int)setting('max_consecutive_days', '6');
    $blockLen = max(1, (int)setting('night_block_length', '3'));
    $restDays = max(1, (int)setting('rest_days_after_nights', '2'));
    $dutyCodes = array_keys(array_filter($types, fn($t) => $t['is_duty'] && $t['min_staff'] > 0));
    // Fill nights first, then the shift with the most staff needed
    usort($dutyCodes, fn($a, $b) => ($a === 'N' ? -1 : ($b === 'N' ? 1 : $types[$b]['min_staff'] <=> $types[$a]['min_staff'])));
    $extraCode = isset($types['M']) ? 'M' : ($dutyCodes[0] ?? null);
    $offCode   = isset($types['X']) ? 'X' : null;
    $leaveCode = isset($types['L']) ? 'L' : $offCode;

    // Starting state: replay the last 14 days before this month
    $state = [];
    foreach ($ids as $id) { $state[$id] = gen_state_new(); }
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        $start = date('Y-m-d', mktime(0, 0, 0, $m, 1 - 14, $y));
        $end   = date('Y-m-d', mktime(0, 0, 0, $m, 0, $y));
        $prev = [];
        foreach (q("SELECT staff_id, duty_date, shift_code FROM roster_entries WHERE staff_id IN ($in) AND duty_date BETWEEN ? AND ?",
                   array_merge($ids, [$start, $end]))->fetchAll() as $r) {
            $prev[$r['staff_id']][$r['duty_date']] = $r['shift_code'];
        }
        foreach ($ids as $id) {
            for ($t = strtotime($start); $t <= strtotime($end); $t += 86400) {
                $state[$id] = gen_state_apply($state[$id], $prev[$id][date('Y-m-d', $t)] ?? null, $types, $blockLen, $restDays);
            }
        }
    }

    // A fair share of duty days for the month: about 5 in 7
    $target = (int)round($days * 5 / 7);
    $monthStartDuty = array_map(fn($st) => $st['duty'], $state);
    $written = 0;

    $db = db();
    $db->beginTransaction();
    try {
        for ($d = 1; $d <= $days; $d++) {
            $date    = ymd($y, $m, $d);
            $weekday = (int)date('N', strtotime($date)); // 1 = Monday
            $today   = [];
            $free    = [];

            foreach ($ids as $id) {
                if (isset($leave[$id][$d])) {
                    $today[$id] = $leaveCode;
                } elseif (!$overwrite && isset($grid[$id][$d])) {
                    $today[$id] = $grid[$id][$d];
                } else {
                    $free[$id] = true;
                }
            }

            $need = [];
            foreach ($dutyCodes as $c) { $need[$c] = (int)$types[$c]['min_staff']; }
            foreach ($today as $c) { if (isset($need[$c])) { $need[$c]--; } }

            $canWork = function (int $id, bool $strict) use (&$state, $maxRun): bool {
                $s = $state[$id];
                if ($s['restOwed'] > 0 || $s['streak'] >= $maxRun) { return false; }
                if ($s['nightRun'] > 0) { return false; } // left a night block: rest first
                return !$strict || array_sum($s['last7']) < 5;
            };

            // People part-way through a night block carry on if nights are still needed
            foreach (array_keys($free) as $id) {
                $s = $state[$id];
                if ($s['nightRun'] > 0 && $s['nightRun'] < $blockLen && $s['streak'] < $maxRun
                    && isset($need['N']) && $need['N'] > 0) {
                    $today[$id] = 'N';
                    $need['N']--;
                    unset($free[$id]);
                } elseif ($s['nightRun'] > 0) {
                    $state[$id]['restOwed'] = max($s['restOwed'], $restDays);
                }
            }

            foreach ($dutyCodes as $c) {
                foreach ([true, false] as $strict) {
                    if ($need[$c] <= 0) { break; }
                    $cands = array_filter(array_keys($free), fn($id) => $canWork($id, $strict));
                    usort($cands, function ($a, $b) use (&$state, $c) {
                        $sa = $state[$a]; $sb = $state[$b];
                        if ($c === 'N' && $sa['nights'] !== $sb['nights']) { return $sa['nights'] <=> $sb['nights']; }
                        return [$sa['duty'], array_sum($sa['last7']), $a] <=> [$sb['duty'], array_sum($sb['last7']), $b];
                    });
                    foreach ($cands as $id) {
                        if ($need[$c] <= 0) { break; }
                        $today[$id] = $c;
                        $need[$c]--;
                        unset($free[$id]);
                    }
                }
            }

            // Everybody else: extra Morning on weekdays if they are under their share, otherwise off
            foreach (array_keys($free) as $id) {
                $s = $state[$id];
                // pace extra shifts across the month so the last week is not left empty
                $extra = $extraCode && $weekday <= 5 && $canWork($id, true) && $s['duty'] < $monthStartDuty[$id] + ceil($target * $d / $days);
                $today[$id] = $extra ? $extraCode : $offCode;
            }

            foreach ($ids as $id) {
                $code = $today[$id] ?? null;
                $fromGen = isset($free[$id]) || !isset($grid[$id][$d]) || $overwrite || isset($leave[$id][$d]);
                if ($code !== null && $fromGen && ($grid[$id][$d] ?? null) !== $code) {
                    set_entry((int)$id, $date, $code);
                    $written++;
                }
                $state[$id] = gen_state_apply($state[$id], $code, $types, $blockLen, $restDays);
            }
        }
        ensure_roster_month($y, $m, $deptId);
        $db->commit();
    } catch (Throwable $ex) {
        $db->rollBack();
        throw $ex;
    }
    return ['written' => $written, 'staff' => count($ids)];
}
