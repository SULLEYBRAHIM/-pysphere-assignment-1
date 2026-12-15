<?php $m = $meeting; $manage = $auth->can('meetings.manage'); ?>
<div class="page-head">
    <div><h1><?= e($m['title']) ?></h1><p><?= fmt_datetime($m['meeting_at']) ?><?= $m['venue'] ? ' · ' . e($m['venue']) : '' ?> · <?= e(ucfirst($m['meeting_type'])) ?> · <?= status_badge($m['status']) ?></p></div>
    <div class="page-actions"><a class="btn btn-ghost" href="<?= e(url('meetings')) ?>">All meetings</a></div>
</div>
<div class="stats">
    <div class="stat"><span>Present</span><strong><?= $counts['present'] ?></strong></div>
    <div class="stat"><span>Excused</span><strong><?= $counts['excused'] ?></strong></div>
    <div class="stat alert"><span>Absent</span><strong><?= $counts['absent'] ?></strong></div>
</div>
<div class="split">
<section class="card">
    <h2>Attendance register</h2>
    <?php if ($manage): ?>
    <form method="post" action="<?= e(url('meetings/attendance')) ?>"><?= csrf_field() ?><input type="hidden" name="meeting_id" value="<?= (int) $m['id'] ?>">
        <p><button type="button" class="btn btn-ghost btn-sm" data-mark-all="present">Mark everyone present</button></p>
    <?php endif; ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Member</th><th>No.</th><th>Present</th><th>Excused</th><th>Absent</th></tr></thead>
        <tbody>
        <?php foreach ($roster as $r): ?>
            <tr><td><?= e($r['full_name']) ?></td><td><?= e($r['membership_no']) ?></td>
            <?php foreach (['present', 'excused', 'absent'] as $s): ?>
                <td><?php if ($manage): ?><input type="radio" name="status[<?= (int) $r['id'] ?>]" value="<?= $s ?>" aria-label="<?= e($r['full_name'] . ' ' . $s) ?>"<?= checked($r['status'] === $s) ?>><?php else: ?><?= $r['status'] === $s ? '✓' : '' ?><?php endif; ?></td>
            <?php endforeach; ?></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php if ($manage): ?><div class="form-actions"><button type="submit">Save attendance</button></div></form><?php endif; ?>
</section>
<aside>
<section class="card">
    <h2>Agenda and minutes</h2>
    <?php if ($manage): ?>
    <form method="post" action="<?= e(url('meetings/update')) ?>" class="stack"><?= csrf_field() ?>
        <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
        <label>Title<input name="title" required maxlength="180" value="<?= e($m['title']) ?>"></label>
        <label>Type<select name="meeting_type"><?php foreach (['general', 'executive', 'emergency'] as $t): ?><option value="<?= $t ?>"<?= selected($m['meeting_type'], $t) ?>><?= ucfirst($t) ?></option><?php endforeach; ?></select></label>
        <label>Date and time<input type="datetime-local" name="meeting_at" required value="<?= e(str_replace(' ', 'T', substr($m['meeting_at'], 0, 16))) ?>"></label>
        <label>Venue<input name="venue" maxlength="180" value="<?= e($m['venue'] ?? '') ?>"></label>
        <label>Status<select name="status"><?php foreach (['scheduled', 'held', 'cancelled'] as $s): ?><option value="<?= $s ?>"<?= selected($m['status'], $s) ?>><?= ucfirst($s) ?></option><?php endforeach; ?></select></label>
        <label>Agenda<textarea name="agenda"><?= e($m['agenda'] ?? '') ?></textarea></label>
        <label>Minutes<textarea name="minutes" rows="10"><?= e($m['minutes'] ?? '') ?></textarea></label>
        <button type="submit">Save</button>
    </form>
    <?php else: ?>
        <h3>Agenda</h3><p class="pre"><?= e($m['agenda'] ?: 'None recorded.') ?></p>
        <h3>Minutes</h3><p class="pre"><?= e($m['minutes'] ?: 'Not yet recorded.') ?></p>
    <?php endif; ?>
</section>
</aside>
</div>
