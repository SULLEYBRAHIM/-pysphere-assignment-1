<div class="page-head"><div><h1>Elections and office holders</h1><p>A record of elections held and who serves in each office. This is a register of results, not a voting system.</p></div></div>
<section class="card" id="holders">
    <h2>Current office holders</h2>
    <div class="table-wrap"><table>
        <thead><tr><th>Office</th><th>Holder</th><th>Term</th><th>Election</th></tr></thead>
        <tbody><?php foreach ($current as $t): ?>
            <tr><td><strong><?= e($t['office']) ?></strong></td><td><a href="<?= e(url('members/show', ['id' => $t['member_id']])) ?>"><?= e($t['full_name']) ?></a></td><td><?= fmt_date($t['starts_on']) ?> – <?= $t['ends_on'] ? fmt_date($t['ends_on']) : 'open' ?></td><td><?= e($t['election'] ?? '—') ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$current): ?><tr><td colspan="4" class="muted">No office holders recorded.</td></tr><?php endif; ?></tbody>
    </table></div>
</section>
<?php if ($auth->can('elections.manage')): ?>
<div class="grid grid-2">
    <section class="card" id="new-election"><h2>Record an election</h2>
        <form method="post" action="<?= e(url('elections/store')) ?>" class="stack"><?= csrf_field() ?>
            <label>Title<input name="title" required maxlength="180" placeholder="2027 executive elections"></label>
            <label>Date<input type="date" name="election_date" required></label>
            <label>Notes<textarea name="notes" placeholder="Returning officer, turnout, observations"></textarea></label>
            <button type="submit">Save election</button></form></section>
    <section class="card" id="new-holder"><h2>Record an office holder</h2>
        <form method="post" action="<?= e(url('elections/terms/store')) ?>" class="stack"><?= csrf_field() ?>
            <label>Office<input name="office" required maxlength="80" list="offices"></label>
            <datalist id="offices"><option>President</option><option>Vice President</option><option>Secretary</option><option>Assistant Secretary</option><option>Treasurer</option><option>Financial Secretary</option><option>Organiser</option><option>Public Relations Officer</option></datalist>
            <label>Member<select name="member_id" required><?php foreach ($members as $id => $n): ?><option value="<?= $id ?>"><?= e($n) ?></option><?php endforeach; ?></select></label>
            <label>Election<select name="election_id"><option value="">Not linked (appointed)</option><?php foreach ($elections as $el): ?><option value="<?= (int) $el['id'] ?>"><?= e($el['title']) ?></option><?php endforeach; ?></select></label>
            <div class="form-grid"><label>Term starts<input type="date" name="starts_on" required></label><label>Term ends<input type="date" name="ends_on"></label></div>
            <button type="submit">Save</button></form></section>
</div>
<?php endif; ?>
<div class="grid grid-2">
<section class="card"><h2>Elections</h2>
    <ul class="tasks"><?php foreach ($elections as $el): ?><li><span><?= e($el['title']) ?><?= $el['notes'] ? '<br><small class="muted">' . e($el['notes']) . '</small>' : '' ?></span><small><?= fmt_date($el['election_date']) ?> · <?= (int) $el['terms'] ?> offices</small></li><?php endforeach; ?></ul>
    <?php if (!$elections): ?><p class="muted">None recorded.</p><?php endif; ?></section>
<section class="card" id="past"><h2>Past office holders</h2>
    <ul class="tasks"><?php foreach ($past as $t): ?><li><span><?= e($t['office']) ?>: <?= e($t['full_name']) ?></span><small><?= fmt_date($t['starts_on']) ?> – <?= fmt_date($t['ends_on']) ?></small></li><?php endforeach; ?></ul>
    <?php if (!$past): ?><p class="muted">None recorded.</p><?php endif; ?></section>
</div>
