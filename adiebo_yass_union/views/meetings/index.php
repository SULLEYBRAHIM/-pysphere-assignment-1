<div class="page-head"><div><h1>Meetings</h1><p>Schedule meetings, keep minutes and take attendance.</p></div></div>
<?php if ($auth->can('meetings.manage')): ?>
<details class="panel" id="new"<?= old('title') !== '' ? ' open' : '' ?>>
    <summary>Schedule a meeting</summary>
    <div><form method="post" action="<?= e(url('meetings/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Title<input name="title" required maxlength="180" value="<?= e(old('title')) ?>"></label>
            <label>Type<select name="meeting_type"><option value="general">General meeting</option><option value="executive"<?= selected(old('meeting_type'), 'executive') ?>>Executive meeting</option><option value="emergency"<?= selected(old('meeting_type'), 'emergency') ?>>Emergency meeting</option></select></label>
            <label>Date and time<input type="datetime-local" name="meeting_at" required value="<?= e(old('meeting_at')) ?>"></label>
            <label>Venue<input name="venue" maxlength="180" value="<?= e(old('venue')) ?>"></label>
            <label class="full">Agenda<textarea name="agenda"><?= e(old('agenda')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Schedule</button></div>
    </form></div>
</details>
<?php endif; ?>
<div class="table-wrap"><table>
    <thead><tr><th>Date</th><th>Meeting</th><th>Type</th><th>Venue</th><th class="num">Present</th><th>Minutes</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($meetings as $m): ?>
        <tr><td class="nowrap"><?= fmt_datetime($m['meeting_at']) ?></td><td><a href="<?= e(url('meetings/show', ['id' => $m['id']])) ?>"><?= e($m['title']) ?></a></td>
            <td><?= e(ucfirst($m['meeting_type'])) ?></td><td><?= e($m['venue'] ?? '—') ?></td>
            <td class="num"><?= $m['marked'] ? (int) $m['present'] . ' / ' . (int) $m['marked'] : '—' ?></td>
            <td><?= $m['minutes'] ? 'Recorded' : '<span class="muted">None</span>' ?></td><td><?= status_badge($m['status']) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$meetings): ?><tr><td colspan="7"><?= $view->partial('partials/empty', ['message' => 'No meetings yet.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
