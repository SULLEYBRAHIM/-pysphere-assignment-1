<?php
const API = true;
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
if (!is_post()) json_out(['error' => 'POST only.'], 405);
try {
    $id = checkout(json_in(), $u);
    $s = row('SELECT txn_no, total, change_due FROM sales WHERE id=?', [$id]);
    json_out(['id' => $id, 'number' => $s['txn_no'], 'total' => $s['total'], 'change' => $s['change_due']]);
} catch (UserError $ex) {
    json_out(['error' => $ex->getMessage()], 422);
}
