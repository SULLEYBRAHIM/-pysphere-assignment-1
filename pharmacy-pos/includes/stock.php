<?php
// Every change to batches.qty goes through move_stock(), which also writes the ledger.

/** Units that can be sold today, as a subquery for a medicines row aliased m. */
const ON_HAND = '(SELECT COALESCE(SUM(b.qty),0) FROM batches b WHERE b.medicine_id=m.id AND b.expiry_date>CURDATE())';

function move_stock(array $batch, int $change, string $type, string $ref, string $note, int $userId): void
{
    $st = run('UPDATE batches SET qty=CAST(qty AS SIGNED)+? WHERE id=? AND CAST(qty AS SIGNED)+?>=0', [$change, $batch['id'], $change]);
    if ($st->rowCount() !== 1) throw new UserError('That would take the batch below zero.');
    insert('stock_movements', ['medicine_id' => $batch['medicine_id'], 'batch_id' => $batch['id'], 'type' => $type, 'qty_change' => $change,
        'reference' => $ref, 'note' => $note, 'user_id' => $userId, 'created_at' => date('Y-m-d H:i:s')]);
}

/** Sets a batch to a counted quantity, or writes the whole batch off. */
function adjust_batch(int $batchId, int $counted, string $reason, string $type, int $userId): void
{
    $reason = required($reason, 'Reason', 255);
    tx(function () use ($batchId, $counted, $reason, $type, $userId) {
        $b = row('SELECT * FROM batches WHERE id=? FOR UPDATE', [$batchId]);
        if (!$b) throw new UserError('That batch does not exist.');
        $change = $counted - (int)$b['qty'];
        if ($change === 0) throw new UserError('The batch already holds that quantity.');
        move_stock($b, $change, $type, '', $reason, $userId);
        audit('stock_' . $type, "Batch {$b['batch_no']} " . ($change > 0 ? '+' : '') . "$change: $reason", $userId);
    });
}

/** Records a delivery. $lines: [medicine_id, batch_no, expiry_date, qty, unit_cost]. */
function receive_purchase(array $head, array $lines, int $userId): int
{
    if (!valid_date($head['purchase_date'])) throw new UserError('Enter the delivery date.');
    if ($head['purchase_date'] > date('Y-m-d')) throw new UserError('The delivery date is in the future.');
    $total = 0;
    foreach ($lines as $i => &$l) {
        $n = 'Line ' . ($i + 1) . ': ';
        $l['medicine_id'] = whole($l['medicine_id'], $n . 'medicine', 1, PHP_INT_MAX);
        $l['batch_no'] = required($l['batch_no'], $n . 'batch number', 60);
        $l['qty'] = whole($l['qty'], $n . 'quantity', 1, 1000000);
        if (!valid_date($l['expiry_date'])) throw new UserError($n . 'enter the expiry date.');
        if ($l['expiry_date'] <= date('Y-m-d')) throw new UserError($n . 'this batch has already expired. Send it back to the supplier.');
        if ($l['unit_cost'] === '' || ($c = cents($l['unit_cost'])) < 0) throw new UserError($n . 'enter the unit cost.');
        $l['unit_cost'] = dec($c);
        $total += $c * $l['qty'];
    }
    unset($l);
    if (!$lines) throw new UserError('Add at least one medicine.');
    if ($total > 999999999999) throw new UserError('The purchase total is too large.');
    $paid = cents($head['amount_paid']);
    if ($paid < 0 || $paid > $total) throw new UserError('Amount paid must be between 0 and the purchase total (' . money(dec($total)) . ').');

    return tx(function () use ($head, $lines, $total, $paid, $userId) {
        if (!val('SELECT 1 FROM suppliers WHERE id=? AND active=1', [$head['supplier_id']])) throw new UserError('Choose a supplier.');
        $pid = insert('purchases', ['supplier_id' => $head['supplier_id'], 'invoice_no' => limited($head['invoice_no'], 'Invoice number', 60),
            'purchase_date' => $head['purchase_date'], 'total' => dec($total), 'amount_paid' => dec($paid),
            'notes' => limited($head['notes'], 'Notes', 255), 'user_id' => $userId]);
        foreach ($lines as $l) {
            if (!val('SELECT 1 FROM medicines WHERE id=? AND active=1', [$l['medicine_id']])) throw new UserError('One of the medicines no longer exists.');
            $bid = insert('batches', ['medicine_id' => $l['medicine_id'], 'purchase_id' => $pid, 'batch_no' => $l['batch_no'],
                'expiry_date' => $l['expiry_date'], 'unit_cost' => $l['unit_cost'], 'qty_received' => $l['qty'], 'qty' => 0]);
            move_stock(['id' => $bid, 'medicine_id' => $l['medicine_id']], $l['qty'], 'purchase', "PUR-$pid", '', $userId);
        }
        audit('purchase', "PUR-$pid " . dec($total), $userId);
        return $pid;
    });
}
