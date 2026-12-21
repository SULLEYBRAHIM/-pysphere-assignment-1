<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$mine = $u['role'] === 'cashier'; // cashiers see their own figures, without profit
$where = $mine ? ' AND user_id=' . (int)$u['id'] : '';
$sales = row("SELECT COUNT(*) n, COALESCE(SUM(total),0) t FROM sales WHERE created_at>=CURDATE()$where");
$refunds = val("SELECT COALESCE(SUM(total),0) FROM sale_returns WHERE created_at>=CURDATE()$where");

$byDay = array_column(rows("SELECT DATE(created_at) d, SUM(total) t FROM sales WHERE created_at>=CURDATE()-INTERVAL 13 DAY$where GROUP BY DATE(created_at)"), 't', 'd');
$back = array_column(rows("SELECT DATE(created_at) d, SUM(total) t FROM sale_returns WHERE created_at>=CURDATE()-INTERVAL 13 DAY$where GROUP BY DATE(created_at)"), 't', 'd');
$points = [];
for ($i = 13; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $points[] = ['label' => date('j M', strtotime($d)), 'value' => (float)($byDay[$d] ?? 0) - (float)($back[$d] ?? 0)];
}
$warn = (int)setting('expiry_warning_days');
$low = rows('SELECT * FROM (SELECT m.id, m.name, m.strength, m.form, m.reorder_level, ' . ON_HAND . ' on_hand FROM medicines m WHERE m.active=1) x WHERE on_hand<=reorder_level ORDER BY on_hand, name');
$exp = rows("SELECT b.*, m.name, m.strength, m.form FROM batches b JOIN medicines m ON m.id=b.medicine_id WHERE b.qty>0 AND b.expiry_date<=CURDATE()+INTERVAL $warn DAY ORDER BY b.expiry_date");
$shift = open_shift((int)$u['id']);
page_header('Dashboard', '<a class="btn main" href="pos.php">New sale</a>'); ?>
<section class="stats">
  <div><span><?= $mine ? 'My sales today' : 'Sales today' ?></span><strong><?= money($sales['t'] - $refunds) ?></strong><small><?= (float)$refunds > 0 ? 'after ' . money($refunds) . ' refunded' : 'no refunds' ?></small></div>
  <div><span>Receipts today</span><strong><?= (int)$sales['n'] ?></strong><small><?= $sales['n'] ? money($sales['t'] / $sales['n']) . ' average' : 'none yet' ?></small></div>
  <div><span>Low stock</span><strong><?= count($low) ?></strong><small>at or below reorder level</small></div>
  <div><span>Expiry</span><strong><?= count($exp) ?></strong><small>batches expired or within <?= $warn ?> days</small></div>
</section>
<?php if (!$shift): ?><div class="flash warn">Your cash drawer is closed. <a href="shifts.php">Open it</a> before selling.</div><?php endif ?>
<?php bar_chart(($mine ? 'My net sales' : 'Net sales') . ', last 14 days', $points) ?>
<div class="two">
  <section class="panel"><h2>Reorder</h2>
    <?php if (!$low): ?><p class="empty">Everything is above its reorder level.</p><?php else: ?>
    <table><tr><th>Medicine</th><th class="r">In stock</th><th class="r">Reorder at</th></tr>
    <?php foreach (array_slice($low, 0, 8) as $m): ?>
      <tr><td><?= e(med_label($m)) ?></td><td class="r"><?= $m['on_hand'] == 0 ? '<span class="tag bad">Out</span>' : (int)$m['on_hand'] ?></td><td class="r"><?= (int)$m['reorder_level'] ?></td></tr>
    <?php endforeach ?></table>
    <?php if (count($low) > 8): ?><a href="medicines.php?show=low">All <?= count($low) ?></a><?php endif; endif ?>
  </section>
  <section class="panel"><h2>Expiring first</h2>
    <?php if (!$exp): ?><p class="empty">Nothing expires in the next <?= $warn ?> days.</p><?php else: ?>
    <table><tr><th>Medicine</th><th>Batch</th><th class="r">Qty</th><th>Status</th></tr>
    <?php foreach (array_slice($exp, 0, 8) as $b): ?>
      <tr><td><?= e(med_label($b)) ?></td><td><?= e($b['batch_no']) ?></td><td class="r"><?= (int)$b['qty'] ?></td><td><?= expiry_tag($b['expiry_date']) ?></td></tr>
    <?php endforeach ?></table>
    <?php if (!$mine): ?><a href="stock.php">Stock and expiry</a><?php endif; endif ?>
  </section>
</div>
<?php page_footer();
