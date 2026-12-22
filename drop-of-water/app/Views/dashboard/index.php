<?php
use App\Core\{Auth, Clock, Money};

App\Core\View::$scripts = ['chart.umd.min', 'charts'];
$m = $d['members'];
$level = $d['due_count'] ? (int) round($d['covered_count'] / $d['due_count'] * 100) : 0;
$chart = static function (string $key, string $title, string $about, string $kind, string $unit) use ($d): string {
    $c = $d['charts'][$key];
    ob_start() ?>
    <section class="card"><header><div><h2><?= e($title) ?></h2><p><?= e($about) ?></p></div><button type="button" class="btn small" data-table-toggle>Show table</button></header>
      <div class="body">
        <?php if (count($c['series']) > 1): ?><p class="legend" style="margin-bottom:10px"><?php foreach ($c['series'] as $i => $s): ?><span><i style="background:var(--c<?= $i + 1 ?>)"></i><?= e($s['name']) ?></span><?php endforeach ?></p><?php endif ?>
        <div class="chart"><canvas data-chart="<?= e(json_encode($c)) ?>" data-kind="<?= $kind ?>" data-unit="<?= $unit ?>" role="img" aria-label="<?= e("$title. Use Show table for the figures.") ?>"></canvas></div>
        <div class="chart-table" hidden><table class="dense"><thead><tr><th></th><?php foreach ($c['series'] as $s): ?><th class="r"><?= e($s['name']) ?></th><?php endforeach ?></tr></thead><tbody>
          <?php foreach ($c['labels'] as $i => $label): ?><tr><td><?= e($label) ?></td><?php foreach ($c['series'] as $s): ?><td class="r"><?= $unit === 'money' ? Money::format((int) round($s['data'][$i] * 100)) : (int) $s['data'][$i] ?></td><?php endforeach ?></tr><?php endforeach ?>
        </tbody></table></div>
      </div></section>
    <?php return (string) ob_get_clean();
};
?>
<div class="head"><div><h1><?= e(fdate(Clock::today(), 'l, j F Y')) ?></h1><p><?= can('members.view_all') ? 'All members' : 'Members assigned to you' ?></p></div>
  <div class="actions"><?php if (can('members.create')): ?><a class="btn" href="<?= url('/members/new') ?>"><?= icon('user-plus') ?>Register member</a><?php endif ?><?php if (can('contributions.create')): ?><a class="btn primary" href="<?= url('/contributions/new') ?>"><?= icon('hand-coins') ?>Record contribution</a><?php endif ?></div></div>

<?php if ($d['pending_tx'] && can('transactions.approve')): ?><div class="alert warn"><?= icon('clock') ?><span><a href="<?= url('/transactions', ['status' => 'pending']) ?>"><?= plural($d['pending_tx'], 'payment') ?> waiting for approval</a></span></div><?php endif ?>
<?php if ($d['pending_wd'] && can('withdrawals.approve')): ?><div class="alert warn"><?= icon('clock') ?><span><a href="<?= url('/withdrawals', ['status' => 'pending']) ?>"><?= plural($d['pending_wd'], 'withdrawal request') ?> waiting for review</a></span></div><?php endif ?>

<section class="hero">
  <div class="say"><div><p>Collected today</p><div class="big"><?= Money::format($d['today']) ?></div><p><?= Money::format($d['yesterday']) ?> yesterday</p></div>
    <dl class="pair"><div><dt>This week</dt><dd><?= Money::format($d['week']) ?></dd></div><div><dt>This month</dt><dd><?= Money::format($d['month']) ?></dd></div><div><dt>This year</dt><dd><?= Money::format($d['year']) ?></dd></div></dl></div>
  <div class="tank" style="--level:<?= $level ?>"><div class="water" aria-hidden="true"></div><strong><?= $d['covered_count'] ?> of <?= $d['due_count'] ?></strong><span>members are paid up for today</span></div>
</section>

<nav class="attention" aria-label="Members to follow up">
  <a href="<?= url('/members', ['position' => 'expires_today']) ?>"><b><?= (int) $m['expiring_today'] ?></b><span><i class="dot" style="background:var(--cal-expires)"></i>Cover expires today</span></a>
  <a href="<?= url('/members', ['position' => 'due_tomorrow']) ?>"><b><?= (int) $m['due_tomorrow'] ?></b><span><i class="dot" style="background:var(--cal-advance)"></i>Due for payment tomorrow</span></a>
  <a href="<?= url('/members', ['position' => 'overdue']) ?>"><b><?= (int) $m['overdue'] ?></b><span><i class="dot" style="background:var(--cal-overdue)"></i>Members overdue</span></a>
  <a href="<?= can('reports.view') ? url('/reports/outstanding') : url('/members', ['position' => 'overdue']) ?>"><b><?= Money::format($d['outstanding']) ?></b><span>Outstanding over <?= plural($d['outstanding_days'], 'day') ?></span></a>
</nav>

<div class="two">
  <?= $chart('daily', 'Daily collections', 'Last 30 days', 'line', 'money') ?>
  <section class="card"><header><h2>Savings held</h2></header><div class="body"><dl class="rows">
    <div><dt>Total savings collected</dt><dd><?= money($m['deposits']) ?></dd></div>
    <div><dt>Total withdrawals</dt><dd><?= money($m['withdrawals']) ?></dd></div>
    <div><dt>Reserved for approved withdrawals</dt><dd><?= Money::format($d['reserved']) ?></dd></div>
    <div><dt>Available member balances</dt><dd><?= Money::format(Money::minor($m['balance']) - $d['reserved']) ?></dd></div>
    <div><dt>Registered members</dt><dd><a href="<?= url('/members') ?>"><?= (int) $m['total'] ?></a></dd></div>
    <div><dt>Active members</dt><dd><a href="<?= url('/members', ['status' => 'Active']) ?>"><?= (int) $m['active'] ?></a></dd></div>
  </dl></div></section>
</div>
<div class="half">
  <?= $chart('flow', 'Contributions and withdrawals', 'Last 12 months', 'bar', 'money') ?>
  <?= $chart('standing', 'Paid and overdue members', 'Active members today', 'status', 'count') ?>
  <?= $chart('monthly', 'Monthly savings', 'Contributions, last 12 months', 'bar', 'money') ?>
  <?= $chart('growth', 'Registered members', 'Running total, last 12 months', 'line', 'count') ?>
</div>
<div class="two">
  <section class="card"><header><h2>Latest transactions</h2><?php if (can('transactions.view')): ?><a href="<?= url('/transactions') ?>">See all</a><?php endif ?></header>
    <div class="table"><table class="stack-table"><thead><tr><th>Member</th><th>Type</th><th>Recorded</th><th>Status</th><th class="r">Amount</th></tr></thead><tbody>
      <?php foreach ($d['recent'] as $t): ?><tr><td><a class="strong" href="<?= url('/transactions/' . $t['id']) ?>"><?= e($t['member_name']) ?></a></td><td><?= e(ucfirst($t['type'])) ?><?= $t['method_name'] ? ', ' . e($t['method_name']) : '' ?></td><td class="nowrap"><?= fdatetime($t['transaction_date']) ?></td><td><?= badge($t['status']) ?></td><td class="r strong"><?= money($t['amount']) ?></td></tr><?php endforeach ?>
    </tbody></table><?php if (!$d['recent']): ?><div class="empty"><?= icon('coins') ?>No payments yet. Register a member, then record the first contribution.</div><?php endif ?></div></section>
  <section class="card"><header><h2>Collect next</h2></header><div class="body">
    <?php foreach ($d['expiring'] as $x): ?><div class="person" style="padding:8px 0"><?= avatar($x) ?><span style="flex:1"><a class="strong" href="<?= url('/members/' . $x['id']) ?>"><?= e($x['full_name']) ?></a><small><?= e($x['phone']) ?></small></span><small><?= $x['covered_until'] === Clock::today() ? 'Expires today' : 'Expires tomorrow' ?></small></div><?php endforeach ?>
    <?php if (!$d['expiring']): ?><div class="empty"><?= icon('circle-check') ?>Nobody runs out today or tomorrow.</div><?php endif ?>
  </div></section>
</div>
