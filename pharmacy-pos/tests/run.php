<?php
// php tests/run.php
// Builds a throwaway database called <db_name>_test, checks the money and stock
// rules against it, then drops it. The real database is not touched.
if (PHP_SAPI !== 'cli') exit;
const TEST_DB = true;
require __DIR__ . '/../includes/bootstrap.php';
$c = config();

// Child process for the race test: sell one unit, report the outcome.
if (($argv[1] ?? '') === 'sell') {
    [, , $token, $medId, $uid] = $argv;
    try {
        echo 'ok ' . checkout(cart([$medId => 1], ['token' => $token]), row('SELECT * FROM users WHERE id=?', [$uid]));
    } catch (UserError $ex) {
        echo 'refused ' . $ex->getMessage();
    }
    exit;
}

$root = new PDO("mysql:host={$c['db_host']};port={$c['db_port']}", $c['db_user'], $c['db_pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$root->exec("DROP DATABASE IF EXISTS `{$c['db_name']}`");
foreach (['pharmacy_pos.sql', 'demo_data.sql'] as $f) {
    $sql = str_replace('`pharmacy_pos`', "`{$c['db_name']}`", file_get_contents(__DIR__ . "/../database/$f"));
    $st = $root->query($sql);
    while ($st->nextRowset()); // surfaces an error in any statement
}
register_shutdown_function(fn() => $root->exec("DROP DATABASE IF EXISTS `{$c['db_name']}`"));

$pass = $fail = 0;
function ok(string $what, bool $good, $got = null): void
{
    global $pass, $fail;
    $good ? $pass++ : $fail++;
    if (!$good) echo "FAIL $what" . ($got !== null ? ' (got ' . json_encode($got) . ')' : '') . "\n";
}
function same(string $what, $want, $got): void { ok("$what, want " . json_encode($want), $want === $got, $got); }
function refuses(string $what, string $part, callable $fn): void
{
    try { $fn(); ok("$what should be refused", false); }
    catch (UserError $ex) { ok($what, stripos($ex->getMessage(), $part) !== false, $ex->getMessage()); }
}
function med(string $name): array { return row('SELECT * FROM medicines WHERE name=?', [$name]); }
function on_hand(int $id): int { return (int)val('SELECT COALESCE(SUM(qty),0) FROM batches WHERE medicine_id=? AND expiry_date>CURDATE()', [$id]); }
function cart(array $qtys, array $extra = []): array
{
    $lines = $items = [];
    foreach ($qtys as $id => $q) {
        $m = row('SELECT * FROM medicines WHERE id=?', [$id]);
        $lines[] = [cents($m['sell_price']), $q, cents($m['tax_rate'])];
        $items[] = ['id' => $id, 'qty' => $q];
    }
    $p = price_cart($lines, $extra['discount_type'] ?? 'amount', $extra['discount_value'] ?? '0');
    return $extra + ['token' => bin2hex(random_bytes(16)), 'items' => $items, 'expected_total' => dec($p['total']), 'payments' => ['cash' => dec($p['total'])]];
}
$admin = row("SELECT * FROM users WHERE username='admin'");
$pharm = row("SELECT * FROM users WHERE username='pharmacist'");
$cash = row("SELECT * FROM users WHERE username='cashier'");
$para = med('Paracetamol'); $vit = med('Vitamin C'); $amox = med('Amoxicillin'); $azi = med('Azithromycin'); $cough = med('Cough syrup');

// Money
same('cents', [1250, 1200, 5, -310, 0], array_map('cents', ['12.5', '12', '0.05', '-3.10', '']));
foreach (['1.234', 'abc', '1,000', '1e3', '.5'] as $bad) refuses("cents($bad)", 'not a valid', fn() => cents($bad));
same('dec', ['0.05', '-0.05', '12.50'], array_map('dec', [5, -5, 1250]));
mt_srand(7);
for ($i = 0; $i < 300; $i++) {
    $l = [];
    for ($j = mt_rand(1, 8); $j > 0; $j--) $l[] = [mt_rand(1, 9999), mt_rand(1, 20), [0, 500, 1000, 1750][mt_rand(0, 3)]];
    $p = price_cart($l, 'percent', dec(mt_rand(0, 10000)));
    if (array_sum(array_column($p['lines'], 'discount')) !== $p['discount'] || min(array_column($p['lines'], 'discount')) < 0) { ok('discount split adds up', false, $l); break; }
}
ok('300 random discount splits', true);

// Checkout rules
refuses('no drawer', 'drawer', fn() => checkout(cart([$para['id'] => 1]), $cash));
$shift = insert('shifts', ['user_id' => $cash['id'], 'opening_cash' => '50.00']);
insert('shifts', ['user_id' => $pharm['id'], 'opening_cash' => '0.00']);

$sid = checkout(cart([$para['id'] => 15], ['payments' => ['cash' => '40']]), $cash);
$split = rows('SELECT i.qty, b.batch_no FROM sale_items i JOIN batches b ON b.id=i.batch_id WHERE sale_id=? ORDER BY i.id', [$sid]);
same('short-dated batch goes first, rest from the next', [12, 3], array_map('intval', array_column($split, 'qty')));
same('first batch', 'SHORT-01', $split[0]['batch_no']);
$s = row('SELECT * FROM sales WHERE id=?', [$sid]);
same('total and change', ['37.50', '2.50'], [$s['total'], $s['change_due']]);
same('payment is net of change', '37.50', val('SELECT SUM(amount) FROM sale_payments WHERE sale_id=?', [$sid]));

$before = on_hand($vit['id']);
$in = cart([$vit['id'] => 2]);
$a = checkout($in, $cash); $b = checkout($in, $cash);
ok('same token sells once', $a === $b && on_hand($vit['id']) === $before - 2);
same('10% tax on 11.98', '13.18', val('SELECT total FROM sales WHERE id=?', [$a]));

refuses('oversell', 'only 4', fn() => checkout(cart([$azi['id'] => 5], ['rx' => ['patient' => 'P', 'prescriber' => 'D']]), $pharm));
same('oversell leaves stock alone', 4, on_hand($azi['id']));
same('expired stock is not sellable', 60, on_hand($cough['id']));
refuses('expired units', 'only 60', fn() => checkout(cart([$cough['id'] => 61]), $cash));
refuses('stale price', 'price changed', fn() => checkout(['expected_total' => '1.00'] + cart([$para['id'] => 1]), $cash));
refuses('short payment', 'short by', fn() => checkout(cart([$para['id'] => 1], ['payments' => ['cash' => '1']]), $cash));
refuses('card overpay', 'more than the total', fn() => checkout(cart([$para['id'] => 1], ['payments' => ['card' => '50']]), $cash));
refuses('negative payment', 'negative', fn() => checkout(cart([$para['id'] => 1], ['payments' => ['cash' => '10', 'card' => '-1']]), $cash));
refuses('cashier discount limit', 'at most 10%', fn() => checkout(cart([$para['id'] => 4], ['discount_type' => 'percent', 'discount_value' => '11']), $cash));
ok('cashier discount at the limit', checkout(cart([$para['id'] => 4], ['discount_type' => 'percent', 'discount_value' => '10']), $cash) > 0);
refuses('zero quantity', 'Quantity', fn() => checkout(['items' => [['id' => $para['id'], 'qty' => 0]]] + cart([$para['id'] => 1]), $cash));

// Prescriptions
$rx = ['patient' => 'Test Patient', 'prescriber' => 'Dr Test', 'reference' => 'A1'];
refuses('Rx without details', 'Patient name', fn() => checkout(cart([$amox['id'] => 1]), $pharm));
refuses('Rx by cashier alone', 'pharmacist must sign', fn() => checkout(cart([$amox['id'] => 1], ['rx' => $rx]), $cash));
refuses('Rx signed by a cashier', 'cannot approve', fn() => checkout(cart([$amox['id'] => 1], ['rx' => $rx, 'approver' => ['username' => 'cashier', 'password' => 'cashier123']]), $cash));
$r = checkout(cart([$amox['id'] => 1], ['rx' => $rx, 'approver' => ['username' => 'pharmacist', 'password' => 'pharma123']]), $cash);
same('approver recorded', (int)$pharm['id'], (int)val('SELECT rx_approved_by FROM sales WHERE id=?', [$r]));
for ($i = 0; $i < 5; $i++) refuses('wrong password', 'Wrong', fn() => check_credentials('pharmacist', 'nope'));
refuses('lockout, even with the right password', 'Too many', fn() => check_credentials('pharmacist', 'pharma123'));

// Refunds
$sid = checkout(cart([$vit['id'] => 3], ['discount_value' => '1.00', 'discount_type' => 'amount']), $pharm);
$paid = val('SELECT total FROM sales WHERE id=?', [$sid]);
$item = val('SELECT id FROM sale_items WHERE sale_id=?', [$sid]);
$stock = on_hand($vit['id']);
for ($i = 0; $i < 3; $i++) return_sale($sid, [$item => 1], $i === 0 ? [] : [$item], 'cash', 'test', $pharm);
same('refund in 3 steps equals the price paid', $paid, val('SELECT SUM(total) FROM sale_returns WHERE sale_id=?', [$sid]));
same('damaged units stay out, the good one is back', $stock + 1, on_hand($vit['id']));
refuses('refund twice', 'only 0 left', fn() => return_sale($sid, [$item => 1], [], 'cash', 'x', $pharm));

// A full refund must undo the sale: every unit to its own batch, every cent out
$snap = fn() => rows('SELECT id, qty FROM batches ORDER BY id');
$books = fn() => [cents(val('SELECT SUM(total) FROM sales')) - cents(val('SELECT COALESCE(SUM(total),0) FROM sale_returns')), shift_totals(open_shift((int)$pharm['id']))['expected']];
$omep = med('Omeprazole');
[$stock0, $books0] = [$snap(), $books()];
$sid = checkout(cart([$omep['id'] => 14, $vit['id'] => 1]), $pharm); // omeprazole spans two batches
ok('the sale moved stock and money', $snap() !== $stock0 && $books() !== $books0);
$rid = return_sale($sid, null, [], 'cash', 'changed mind', $pharm);
same('full refund restores every batch', $stock0, $snap());
same('full refund restores takings and drawer', $books0, $books());
refuses('full refund twice', 'already refunded', fn() => return_sale($sid, null, [], 'cash', 'x', $pharm));
$card = cart([$vit['id'] => 1]);
$sid = checkout(['payments' => ['card' => $card['expected_total']]] + $card, $pharm);
$held = $books()[1];
run('UPDATE shifts SET opening_cash=opening_cash-? WHERE user_id=?', [dec($held), $pharm['id']]);
refuses('cash refund from an empty drawer', 'drawer holds', fn() => return_sale($sid, null, [], 'cash', 'x', $pharm));
run('UPDATE shifts SET opening_cash=opening_cash+? WHERE user_id=?', [dec($held), $pharm['id']]);
return_sale($sid, null, [], 'card', 'x', $pharm);

// Transaction IDs
$t = val('SELECT txn_no FROM sales WHERE id=?', [$sid]);
ok('sale ID format', (bool)preg_match('/^TXN-' . date('Ymd') . '-\d{6}-\d{2}$/', $t) && txn_valid($t), $t);
ok('refund ID', txn_valid((string)val('SELECT refund_no FROM sale_returns WHERE id=?', [$rid])));
$missed = 0;
for ($i = 0; $i < strlen($t); $i++) if (ctype_digit($t[$i])) for ($d = 0; $d < 10; $d++) if ((string)$d !== $t[$i] && txn_valid(substr_replace($t, (string)$d, $i, 1))) $missed++;
same('every single-digit typo is caught', 0, $missed);
// The upgrade script must number old rows exactly as PHP does.
$had = rows('SELECT id, txn_no FROM sales ORDER BY id');
$hadR = rows('SELECT id, refund_no FROM sale_returns ORDER BY id');
foreach (['ALTER TABLE medicines DROP COLUMN image', 'ALTER TABLE sales DROP COLUMN txn_no', 'ALTER TABLE sale_returns DROP COLUMN refund_no', "DELETE FROM settings WHERE name IN ('tax_id','logo','return_policy')"] as $q) run($q);
$st = $root->query(str_replace('`pharmacy_pos`', "`{$c['db_name']}`", file_get_contents(__DIR__ . '/../database/upgrade_2.sql')));
while ($st->nextRowset());
same('upgrade gives the same sale IDs', $had, rows('SELECT id, txn_no FROM sales ORDER BY id'));
same('upgrade gives the same refund IDs', $hadR, rows('SELECT id, refund_no FROM sale_returns ORDER BY id'));

// Drawer: 50 float plus everything the cashier sold for cash
$want = 5000 + cents(val("SELECT SUM(p.amount) FROM sale_payments p JOIN sales s ON s.id=p.sale_id WHERE s.shift_id=? AND p.method='cash'", [$shift]));
same('drawer', $want, shift_totals(row('SELECT * FROM shifts WHERE id=?', [$shift]))['expected']);

// Purchases and corrections
$head = ['supplier_id' => 1, 'invoice_no' => 'T1', 'purchase_date' => date('Y-m-d'), 'amount_paid' => '5', 'notes' => ''];
$line = ['medicine_id' => $azi['id'], 'batch_no' => 'NEW', 'expiry_date' => date('Y-m-d', strtotime('+1 year')), 'qty' => '10', 'unit_cost' => '7.25'];
$pid = receive_purchase($head, [$line], (int)$admin['id']);
same('purchase total', '72.50', val('SELECT total FROM purchases WHERE id=?', [$pid]));
same('stock received', 14, on_hand($azi['id']));
refuses('expired delivery', 'already expired', fn() => receive_purchase($head, [['expiry_date' => date('Y-m-d')] + $line], 1));
refuses('overpaid supplier', 'Amount paid', fn() => receive_purchase(['amount_paid' => '99'] + $head, [$line], 1));
$bid = (int)val("SELECT id FROM batches WHERE batch_no='OLD-01'");
adjust_batch($bid, 0, 'expired', 'writeoff', (int)$admin['id']);
same('written off', 0, (int)val('SELECT qty FROM batches WHERE id=?', [$bid]));
refuses('no-change correction', 'already holds', fn() => adjust_batch($bid, 0, 'x', 'adjustment', 1));

// Ten tills race for the last four units
run("UPDATE batches SET qty=0 WHERE medicine_id=?", [$para['id']]);
run("UPDATE batches SET qty=4 WHERE medicine_id=? ORDER BY expiry_date DESC LIMIT 1", [$para['id']]);
run("DELETE FROM stock_movements WHERE medicine_id=?", [$para['id']]);
$procs = [];
for ($i = 0; $i < 10; $i++) {
    $who = $i % 2 ? $cash['id'] : $pharm['id'];
    $procs[] = [proc_open([PHP_BINARY, __FILE__, 'sell', bin2hex(random_bytes(16)), $para['id'], $who], [1 => ['pipe', 'w'], 2 => STDERR], $pipes), $pipes[1]];
}
$out = array_map(function ($p) { $t = stream_get_contents($p[1]); proc_close($p[0]); return $t; }, $procs);
same('race: exactly 4 sold', 4, count(preg_grep('/^ok /', $out)));
same('race: the other 6 are told why', 6, count(preg_grep('/^refused .*only 0/', $out)));
same('race: stock ends at 0', 0, on_hand($para['id']));

// The ledger must explain every batch quantity
run('DELETE FROM stock_movements WHERE medicine_id=?', [$para['id']]);
same('ledger matches batches', [], rows('SELECT b.id FROM batches b LEFT JOIN stock_movements v ON v.batch_id=b.id WHERE b.medicine_id<>? GROUP BY b.id, b.qty HAVING b.qty<>COALESCE(SUM(v.qty_change),0)', [$para['id']]));
same('payments match sale totals', [], rows('SELECT s.id FROM sales s JOIN sale_payments p ON p.sale_id=s.id GROUP BY s.id, s.total HAVING s.total<>SUM(p.amount)'));
same('item lines match sale totals', [], rows('SELECT s.id FROM sales s JOIN sale_items i ON i.sale_id=s.id GROUP BY s.id, s.total HAVING s.total<>SUM(i.line_total)'));

echo "$pass passed, $fail failed\n";
exit($fail ? 1 : 0);
