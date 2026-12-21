<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
if (is_post()) {
    try {
        if (post('action') === 'open') {
            $float = cents(post('opening_cash'));
            if ($float < 0 || $float > 1000000000) throw new UserError('Enter a sensible opening amount.');
            tx(function () use ($u, $float) {
                row('SELECT id FROM users WHERE id=? FOR UPDATE', [$u['id']]); // one open drawer per person
                if (open_shift((int)$u['id'])) throw new UserError('Your drawer is already open.');
                insert('shifts', ['user_id' => $u['id'], 'opening_cash' => dec($float), 'opened_at' => date('Y-m-d H:i:s')]);
            });
            redirect('pos.php');
        }
        if (post('counted_cash') === '') throw new UserError('Count the drawer and enter the amount.');
        $counted = cents(post('counted_cash'));
        if ($counted < 0 || $counted > 100000000000) throw new UserError('Enter the amount you counted.');
        $notes = limited(post('notes'), 'Notes', 255);
        $diff = tx(function () use ($u, $counted, $notes) {
            $s = open_shift((int)$u['id'], true);
            if (!$s) throw new UserError('Your drawer is already closed.');
            $expected = shift_totals($s)['expected'];
            update('shifts', (int)$s['id'], ['closed_at' => date('Y-m-d H:i:s'), 'expected_cash' => dec($expected), 'counted_cash' => dec($counted), 'notes' => $notes]);
            audit('drawer_closed', 'expected ' . dec($expected) . ', counted ' . dec($counted));
            return $counted - $expected;
        });
        flash($diff === 0 ? 'Drawer closed. The cash matches.' : 'Drawer closed, ' . money(dec(abs($diff))) . ($diff < 0 ? ' short.' : ' over.'), $diff === 0 ? 'ok' : 'warn');
    } catch (UserError $ex) {
        flash($ex->getMessage(), 'err');
    }
    redirect('shifts.php');
}
$shift = open_shift((int)$u['id']);
$cashier = $u['role'] === 'cashier';
$per = 25; $page = page_no();
$w = $cashier ? 'WHERE s.user_id=' . (int)$u['id'] : '';
$total = (int)val("SELECT COUNT(*) FROM shifts s $w");
$list = rows("SELECT s.*, u.full_name FROM shifts s JOIN users u ON u.id=s.user_id $w ORDER BY s.id DESC LIMIT $per OFFSET " . ($page - 1) * $per);
page_header('Cash drawer');
if (!$shift): ?>
<form method="post" class="panel narrow"><h2>Open your drawer</h2><?= csrf_field() ?><input type="hidden" name="action" value="open">
  <?= field('Cash in the drawer now', 'opening_cash', '', ['inputmode' => 'decimal', 'required' => true, 'autofocus' => true, 'placeholder' => '0.00']) ?>
  <button class="btn main">Open and start selling</button></form>
<?php else: $t = shift_totals($shift); ?>
<div class="two">
<section class="panel"><h2>Open since <?= e(date('j M, H:i', strtotime($shift['opened_at']))) ?></h2>
  <table>
    <tr><td>Opening cash</td><td class="r"><?= money($shift['opening_cash']) ?></td></tr>
    <?php foreach (METHODS as $k => $v): ?><tr><td><?= e($v) ?> sales</td><td class="r"><?= money(dec($t['sales'][$k])) ?></td></tr><?php endforeach ?>
    <tr><td>Cash refunds</td><td class="r"><?= money(dec(-$t['refunds']['cash'])) ?></td></tr>
    <tr><th>Expected in drawer</th><th class="r"><?= money(dec($t['expected'])) ?></th></tr>
  </table></section>
<form method="post" class="panel" data-confirm="Close the drawer? You can't sell again until you open a new one."><h2>Close drawer</h2><?= csrf_field() ?><input type="hidden" name="action" value="close">
  <?= field('Cash you counted', 'counted_cash', '', ['inputmode' => 'decimal', 'required' => true]) ?>
  <?= field('Notes', 'notes', '', ['maxlength' => 255]) ?>
  <button class="btn main">Close drawer</button></form>
</div>
<?php endif ?>
<section class="panel"><h2>Drawer history</h2>
<table><tr><th>Person</th><th>Opened</th><th>Closed</th><th class="r">Float</th><th class="r">Expected</th><th class="r">Counted</th><th class="r">Difference</th><th>Notes</th></tr>
<?php foreach ($list as $s): $d = $s['closed_at'] ? cents($s['counted_cash']) - cents($s['expected_cash']) : 0; ?>
<tr><td><?= e($s['full_name']) ?></td><td><?= e(substr($s['opened_at'], 0, 16)) ?></td><td><?= $s['closed_at'] ? e(substr($s['closed_at'], 0, 16)) : '<span class="tag good">Open</span>' ?></td><td class="r"><?= money($s['opening_cash']) ?></td>
<td class="r"><?= $s['closed_at'] ? money($s['expected_cash']) : '' ?></td><td class="r"><?= $s['closed_at'] ? money($s['counted_cash']) : '' ?></td>
<td class="r"><?= !$s['closed_at'] ? '' : ($d === 0 ? 'Matches' : '<span class="tag ' . ($d < 0 ? 'bad">Short ' : 'warn">Over ') . money(dec(abs($d))) . '</span>') ?></td><td><?= e($s['notes']) ?></td></tr>
<?php endforeach ?></table><?php pager($page, $total, $per) ?></section>
<?php page_footer();
