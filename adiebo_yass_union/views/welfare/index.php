<div class="page-head"><div><h1>Welfare events</h1><p>Weddings, naming ceremonies, funerals and other occasions where the union supports a member. Link contribution campaigns and expenses to an event to track what was raised and paid out.</p></div></div>
<?php if ($auth->can('welfare.manage')): ?>
<details class="panel" id="new"<?= old('title') !== '' ? ' open' : '' ?>><summary>Record an event</summary><div>
    <form method="post" action="<?= e(url('welfare/store')) ?>"><?= csrf_field() ?>
        <div class="form-grid">
            <label>Type<select name="event_type"><?php foreach ($types as $k => $l): ?><option value="<?= $k ?>"<?= selected(old('event_type'), $k) ?>><?= $l ?></option><?php endforeach; ?></select></label>
            <label>Description<input name="title" required maxlength="180" value="<?= e(old('title')) ?>"></label>
            <label>Date<input type="date" name="event_date" required value="<?= e(old('event_date')) ?>"></label>
            <label>Member concerned<select name="beneficiary_member_id"><option value="">Not linked</option><?php foreach ($members as $id => $n): ?><option value="<?= $id ?>"<?= selected(old('beneficiary_member_id'), $id) ?>><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label class="full">Notes<textarea name="notes"><?= e(old('notes')) ?></textarea></label>
        </div>
        <div class="form-actions"><button type="submit">Save event</button></div>
    </form>
</div></details>
<?php endif; ?>
<div class="table-wrap"><table>
    <thead><tr><th>Date</th><th>Type</th><th>Event</th><th>Member</th><th class="num">Campaigns</th><th class="num">Collected</th><th class="num">Paid out</th></tr></thead>
    <tbody>
    <?php foreach ($events as $w): ?>
        <tr><td class="nowrap"><?= fmt_date($w['event_date']) ?></td><td><?= e($types[$w['event_type']]) ?></td><td><?= e($w['title']) ?><?= $w['notes'] ? '<br><small class="muted">' . e($w['notes']) . '</small>' : '' ?></td>
            <td><?= e($w['beneficiary'] ?? '—') ?></td><td class="num"><?= (int) $w['campaigns'] ?></td><td class="num"><?= e(money($w['collected'], false)) ?></td><td class="num"><?= e(money($w['paid_out'], false)) ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$events): ?><tr><td colspan="7"><?= $view->partial('partials/empty', ['message' => 'No welfare events recorded.']) ?></td></tr><?php endif; ?>
    </tbody>
</table></div>
