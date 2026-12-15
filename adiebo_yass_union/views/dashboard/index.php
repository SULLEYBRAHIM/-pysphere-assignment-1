<div class="page-head">
    <div><h1>Good <?= (int) date('G') < 12 ? 'morning' : ((int) date('G') < 17 ? 'afternoon' : 'evening') ?>, <?= e(explode(' ', $user['full_name'])[0]) ?></h1>
    <p><?= e(date('l j F Y')) ?></p></div>
    <div class="page-actions">
        <?php if ($auth->can('payments.record')): ?><a class="btn btn-gold" href="<?= e(url('payments/create')) ?>">Record payment</a><?php endif; ?>
        <?php if ($auth->can('members.manage')): ?><a class="btn btn-ghost" href="<?= e(url('members/create')) ?>">Register member</a><?php endif; ?>
    </div>
</div>

<div class="stats">
    <div class="stat"><span>Active members</span><strong><?= number_format($stats['members']) ?></strong><small><?= number_format($stats['households']) ?> households</small></div>
    <div class="stat"><span>Collected this month</span><strong><?= e(money($stats['month'])) ?></strong><small>Confirmed payments since <?= e(date('1 M')) ?></small></div>
    <div class="stat alert"><span>Outstanding on active campaigns</span><strong><?= e(money($stats['arrears'])) ?></strong><small>Excludes waived obligations</small></div>
    <?php if ($balances): ?>
    <div class="stat"><span>Cash, MoMo and bank (ledger)</span><strong><?= e(money(Ayu\Core\Money::toDecimal($balances['Cash on hand'] + $balances['Mobile money'] + $balances['Bank']))) ?></strong><small>Book balances, see Banking for reconciliation</small></div>
    <?php endif; ?>
</div>

<div class="grid grid-2">
    <?php if ($tasks): ?>
    <section class="card">
        <h2>Needs attention</h2>
        <ul class="tasks">
            <?php foreach ($tasks as [$label, $count, $link]): ?>
                <li><a href="<?= e($link) ?>"><?= e($label) ?></a><span class="count<?= $count ? '' : ' zero' ?>"><?= $count ?></span></li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <?php if ($trend): $max = max(1, ...array_values($trend)); ?>
    <section class="card">
        <h2>Confirmed collections, last six months</h2>
        <?php foreach ($trend as $m => $p): ?>
            <div class="bar-row"><span><?= e(date('M Y', strtotime($m . '-01'))) ?></span><progress max="<?= $max ?>" value="<?= $p ?>"></progress><span><?= e(money(Ayu\Core\Money::toDecimal($p))) ?></span></div>
        <?php endforeach; ?>
    </section>
    <?php endif; ?>

    <section class="card">
        <h2>Active contribution campaigns</h2>
        <?php if (!$campaigns): ?><p class="muted">No active campaigns.</p><?php endif; ?>
        <?php foreach ($campaigns as $c): $due = Ayu\Core\Money::toPesewas($c['due']); $paid = Ayu\Core\Money::toPesewas($c['paid']); ?>
            <div class="progress-item">
                <div class="progress-head"><a href="<?= e(url('campaigns/show', ['id' => $c['id']])) ?>"><?= e($c['title']) ?></a><span><?= $due ? round($paid * 100 / $due) : 0 ?>% of <?= e(money($c['due'])) ?></span></div>
                <progress max="<?= max(1, $due) ?>" value="<?= $paid ?>"></progress>
            </div>
        <?php endforeach; ?>
    </section>

    <?php if ($balances): ?>
    <section class="card">
        <h2>Book balances</h2>
        <dl class="details">
            <?php foreach ($balances as $k => $v): ?><dt><?= e($k) ?></dt><dd><?= e(money(Ayu\Core\Money::toDecimal($v))) ?></dd><?php endforeach; ?>
        </dl>
    </section>
    <?php endif; ?>

    <section class="card">
        <h2>Upcoming meetings</h2>
        <?php if (!$meetings): ?><p class="muted">None scheduled.</p><?php endif; ?>
        <ul class="tasks"><?php foreach ($meetings as $m): ?>
            <li><a href="<?= e(url('meetings/show', ['id' => $m['id']])) ?>"><?= e($m['title']) ?></a><small><?= e(fmt_datetime($m['meeting_at'])) ?><?= $m['venue'] ? ' · ' . e($m['venue']) : '' ?></small></li>
        <?php endforeach; ?></ul>
    </section>

    <section class="card">
        <h2>Announcements</h2>
        <?php if (!$news): ?><p class="muted">No announcements.</p><?php endif; ?>
        <?php foreach ($news as $n): ?>
            <h3><?= e($n['title']) ?></h3><p class="pre"><?= e(mb_strimwidth($n['body'], 0, 220, '…')) ?></p>
        <?php endforeach; ?>
    </section>
</div>
