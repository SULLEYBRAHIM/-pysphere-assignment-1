<?php
// Selling and returning. All totals are worked out here from database prices;
// the browser's figures are only compared, never trusted.

const METHODS = ['cash' => 'Cash', 'card' => 'Card', 'mobile' => 'Mobile money'];

function open_shift(int $userId, bool $lock = false): ?array
{
    return row('SELECT * FROM shifts WHERE user_id=? AND closed_at IS NULL ORDER BY id DESC LIMIT 1' . ($lock ? ' FOR UPDATE' : ''), [$userId]);
}

/** Cash that should be in the drawer: float + cash sales - cash refunds. */
function shift_totals(array $shift): array
{
    $t = ['cash' => 0, 'card' => 0, 'mobile' => 0];
    foreach (rows('SELECT p.method, SUM(p.amount) s FROM sale_payments p JOIN sales s ON s.id=p.sale_id WHERE s.shift_id=? GROUP BY p.method', [$shift['id']]) as $r) $t[$r['method']] = cents($r['s']);
    $r = ['cash' => 0, 'card' => 0, 'mobile' => 0];
    foreach (rows('SELECT method, SUM(total) s FROM sale_returns WHERE shift_id=? GROUP BY method', [$shift['id']]) as $x) $r[$x['method']] = cents($x['s']);
    return ['sales' => $t, 'refunds' => $r, 'expected' => cents($shift['opening_cash']) + $t['cash'] - $r['cash']];
}

/**
 * Prices a cart. $lines is a list of [price_cents, qty, tax_basis_points].
 * The discount is spread over lines by cumulative rounding, so the parts always
 * add up to the whole. assets/js/pos.js mirrors this step for step.
 */
function price_cart(array $lines, string $discountType, string $discountValue): array
{
    $subtotal = 0;
    foreach ($lines as $l) $subtotal += $l[0] * $l[1];
    if ($subtotal > 1000000000) throw new UserError('This sale is over the 10,000,000 limit. Split it into smaller sales.');
    $v = cents($discountValue);
    if ($v < 0) throw new UserError('The discount cannot be negative.');
    if ($discountType === 'percent' && $v > 10000) throw new UserError('The discount cannot be more than 100%.');
    $discount = $discountType === 'percent' ? div_round($subtotal * $v, 10000) : $v;
    if ($discount > $subtotal) throw new UserError('The discount is larger than the sale.');

    $out = [];
    $run = $given = $tax = 0;
    foreach ($lines as [$price, $qty, $bp]) {
        $net = $price * $qty;
        $run += $net;
        $upTo = div_round($discount * $run, $subtotal);
        $d = $upTo - $given;
        $given = $upTo;
        $t = div_round(($net - $d) * $bp, 10000);
        $tax += $t;
        $out[] = ['net' => $net, 'discount' => $d, 'tax' => $t];
    }
    return ['subtotal' => $subtotal, 'discount' => $discount, 'tax' => $tax, 'total' => $subtotal - $discount + $tax, 'lines' => $out];
}

/** Completes a sale and returns its id. Safe to call twice with the same token. */
function checkout(array $in, array $user): int
{
    $token = is_string($in['token'] ?? null) ? $in['token'] : '';
    if (!preg_match('/^[0-9a-f]{32}$/', $token)) throw new UserError('Reload the page and try again.');
    $existing = fn() => val('SELECT id FROM sales WHERE client_token=? AND user_id=?', [$token, $user['id']]);
    if ($id = $existing()) return (int)$id;

    $qtys = [];
    foreach (is_array($in['items'] ?? null) ? $in['items'] : [] as $it) {
        $id = whole($it['id'] ?? null, 'Medicine', 1, PHP_INT_MAX);
        $qtys[$id] = ($qtys[$id] ?? 0) + whole($it['qty'] ?? null, 'Quantity', 1, 10000);
    }
    if (!$qtys) throw new UserError('The cart is empty.');

    $meds = [];
    foreach (rows('SELECT * FROM medicines WHERE active=1 AND id IN (' . marks($qtys) . ')', array_keys($qtys)) as $m) $meds[$m['id']] = $m;
    $needsRx = false;
    foreach ($qtys as $id => $q) {
        if (!isset($meds[$id])) throw new UserError('A medicine in the cart is no longer on sale. Remove it and try again.');
        $needsRx = $needsRx || $meds[$id]['rx_required'];
    }

    $text = fn($group, $k) => is_string($in[$group][$k] ?? null) ? trim($in[$group][$k]) : '';
    $rx = ['patient' => '', 'prescriber' => '', 'reference' => ''];
    $approver = null;
    if ($needsRx) {
        $rx['patient'] = required($text('rx', 'patient'), 'Patient name');
        $rx['prescriber'] = required($text('rx', 'prescriber'), 'Prescriber');
        $rx['reference'] = limited($text('rx', 'reference'), 'Prescription number', 100);
        if ($user['role'] !== 'cashier') {
            $approver = (int)$user['id'];
        } elseif (setting('rx_requires_pharmacist') === '1') {
            if ($text('approver', 'username') === '') throw new UserError('A pharmacist must sign for prescription medicines.');
            // Outside the transaction, so failed attempts still count towards the lockout.
            $a = check_credentials($text('approver', 'username'), $in['approver']['password'] ?? '');
            if ($a['role'] === 'cashier' || $a['must_change_password']) throw new UserError('That account cannot approve prescriptions.');
            $approver = (int)$a['id'];
        }
    }

    try {
        return tx(function () use ($in, $user, $token, $qtys, $meds, $rx, $approver) {
            $shift = open_shift((int)$user['id'], true);
            if (!$shift) throw new UserError('Open your cash drawer before selling.');

            $customer = empty($in['customer_id']) ? null : (int)$in['customer_id'];
            if ($customer && !val('SELECT 1 FROM customers WHERE id=? AND active=1', [$customer])) throw new UserError('That customer no longer exists.');

            $lines = [];
            foreach ($qtys as $id => $q) $lines[$id] = [cents($meds[$id]['sell_price']), $q, cents($meds[$id]['tax_rate'])];
            $discountValue = is_scalar($in['discount_value'] ?? '') ? (string)($in['discount_value'] ?? '') : '';
            $priced = price_cart(array_values($lines), ($in['discount_type'] ?? '') === 'percent' ? 'percent' : 'amount', $discountValue);
            if ($user['role'] === 'cashier' && $priced['discount'] > div_round($priced['subtotal'] * cents(setting('max_cashier_discount')), 10000)) {
                throw new UserError('Cashiers can give at most ' . (float)setting('max_cashier_discount') . '% off. Ask a pharmacist or administrator.');
            }
            if (cents($in['expected_total'] ?? '') !== $priced['total']) {
                throw new UserError('A price changed while this sale was open. The new total is ' . money(dec($priced['total'])) . '. Search for the items again to refresh them.');
            }

            [$pay, $tendered, $change] = settle($in['payments'] ?? [], $priced['total']);

            $now = date('Y-m-d H:i:s');
            $saleId = insert('sales', [
                'client_token' => $token, 'user_id' => $user['id'], 'shift_id' => $shift['id'], 'customer_id' => $customer,
                'subtotal' => dec($priced['subtotal']), 'discount' => dec($priced['discount']), 'tax' => dec($priced['tax']),
                'total' => dec($priced['total']), 'tendered' => dec($tendered), 'change_due' => dec($change),
                'rx_patient' => $rx['patient'], 'rx_prescriber' => $rx['prescriber'], 'rx_reference' => $rx['reference'],
                'rx_approved_by' => $approver, 'created_at' => $now,
            ]);
            $txn = txn_no('TXN', $saleId, $now);
            update('sales', $saleId, ['txn_no' => $txn]);
            foreach ($pay as $method => $amt) if ($amt > 0) insert('sale_payments', ['sale_id' => $saleId, 'method' => $method, 'amount' => dec($amt)]);

            $priceOf = array_combine(array_keys($qtys), $priced['lines']);
            ksort($qtys); // every checkout locks medicines in the same order
            foreach ($qtys as $id => $q) sell_line($saleId, $txn, $meds[$id], $q, $priceOf[$id], (int)$user['id']);

            if (!empty($in['held_id'])) run('DELETE FROM held_sales WHERE id=? AND user_id=?', [(int)$in['held_id'], $user['id']]);
            return $saleId;
        });
    } catch (PDOException $ex) {
        // The same sale submitted twice at once: hand back the one that won.
        if (is_duplicate($ex) && ($id = $existing())) return (int)$id;
        throw $ex;
    }
}

/** Splits what was handed over into amounts kept per method, plus change. */
function settle($payments, int $total): array
{
    $pay = [];
    foreach (array_keys(METHODS) as $m) {
        $raw = is_array($payments) ? ($payments[$m] ?? '') : '';
        $pay[$m] = cents(is_scalar($raw) ? $raw : '');
        if ($pay[$m] < 0) throw new UserError('Payments cannot be negative.');
    }
    $tendered = array_sum($pay);
    if ($tendered < $total) throw new UserError('Payment is short by ' . money(dec($total - $tendered)) . '.');
    $change = $tendered - $total;
    if ($change > $pay['cash']) throw new UserError('Card and mobile payments cannot be more than the total.');
    $pay['cash'] -= $change;
    return [$pay, $tendered, $change];
}

/** Takes stock for one cart line, earliest expiry first. */
function sell_line(int $saleId, string $txn, array $med, int $qty, array $price, int $userId): void
{
    $batches = rows('SELECT * FROM batches WHERE medicine_id=? AND qty>0 AND expiry_date>CURDATE() ORDER BY expiry_date, id FOR UPDATE', [$med['id']]);
    $have = array_sum(array_column($batches, 'qty'));
    if ($have < $qty) throw new UserError(med_label($med) . ": only $have in stock, $qty requested.");
    $unit = cents($med['sell_price']);
    $done = $dGiven = $tGiven = 0;
    foreach ($batches as $b) {
        if ($done === $qty) break;
        $n = min((int)$b['qty'], $qty - $done);
        $done += $n;
        $dUp = div_round($price['discount'] * $done, $qty);
        $tUp = div_round($price['tax'] * $done, $qty);
        [$d, $t] = [$dUp - $dGiven, $tUp - $tGiven];
        [$dGiven, $tGiven] = [$dUp, $tUp];
        insert('sale_items', [
            'sale_id' => $saleId, 'medicine_id' => $med['id'], 'batch_id' => $b['id'], 'description' => med_label($med),
            'qty' => $n, 'unit_price' => $med['sell_price'], 'unit_cost' => $b['unit_cost'], 'tax_rate' => $med['tax_rate'],
            'discount' => dec($d), 'tax' => dec($t), 'line_total' => dec($unit * $n - $d + $t),
        ]);
        move_stock($b, -$n, 'sale', $txn, '', $userId);
    }
}

/**
 * Refunds a sale, in full or in part. Units go back into the batch they came
 * from, and the money comes off the refunder's drawer, the day's takings and profit.
 * $items: [sale_item_id => qty], or null for everything not yet returned.
 * $damaged: sale_item_ids that must NOT go back to stock.
 */
function return_sale(int $saleId, ?array $items, array $damaged, string $method, string $reason, array $user): int
{
    if (!isset(METHODS[$method])) throw new UserError('Choose how the money is refunded.');
    $reason = required($reason, 'Reason', 255);
    return tx(function () use ($saleId, $items, $damaged, $method, $reason, $user) {
        $shift = open_shift((int)$user['id'], true);
        if (!$shift) throw new UserError('Open your cash drawer before refunding.');
        $sale = row('SELECT id, txn_no FROM sales WHERE id=? FOR UPDATE', [$saleId]);
        if (!$sale) throw new UserError('That sale does not exist.');
        $lines = [];
        $total = $tax = 0;
        foreach (rows('SELECT * FROM sale_items WHERE sale_id=? ORDER BY medicine_id, id', [$saleId]) as $it) {
            $was = (int)$it['returned_qty'];
            $sold = (int)$it['qty'];
            $n = $items === null ? $sold - $was : whole($items[$it['id']] ?? 0 ?: 0, 'Return quantity', 0);
            if ($n === 0) continue;
            if ($was + $n > $sold) throw new UserError($it['description'] . ': only ' . ($sold - $was) . ' left to return.');
            // Cumulative rounding: returning everything in steps refunds exactly what was paid.
            $part = fn($col) => div_round(cents($it[$col]) * ($was + $n), $sold) - div_round(cents($it[$col]) * $was, $sold);
            $lines[] = [$it, $n, $part('line_total'), $part('tax')];
            $total += $part('line_total');
            $tax += $part('tax');
        }
        if (!$lines) throw new UserError($items === null ? 'Everything on this sale is already refunded.' : 'Enter a quantity to return on at least one item.');
        if ($method === 'cash' && ($have = shift_totals($shift)['expected']) < $total) {
            throw new UserError('Your drawer holds ' . money(dec($have)) . ' but this refund is ' . money(dec($total)) . '. Refund another way, or from a drawer with enough cash.');
        }
        $now = date('Y-m-d H:i:s');
        $rid = insert('sale_returns', ['sale_id' => $saleId, 'user_id' => $user['id'], 'shift_id' => $shift['id'], 'method' => $method,
            'reason' => $reason, 'tax' => dec($tax), 'total' => dec($total), 'created_at' => $now]);
        $no = txn_no('RFD', $rid, $now);
        update('sale_returns', $rid, ['refund_no' => $no]);
        foreach ($lines as [$it, $n, $amt, $t]) {
            $back = !in_array((string)$it['id'], array_map('strval', $damaged), true);
            insert('sale_return_items', ['return_id' => $rid, 'sale_item_id' => $it['id'], 'qty' => $n, 'tax' => dec($t), 'amount' => dec($amt), 'restocked' => (int)$back]);
            run('UPDATE sale_items SET returned_qty=returned_qty+? WHERE id=?', [$n, $it['id']]);
            if ($back) move_stock(['id' => $it['batch_id'], 'medicine_id' => $it['medicine_id']], $n, 'return', $no, $reason, (int)$user['id']);
        }
        audit('refund', $no . ' for ' . $sale['txn_no'] . ' ' . dec($total) . ' ' . $method . ': ' . $reason);
        return $rid;
    });
}
