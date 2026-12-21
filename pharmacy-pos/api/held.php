<?php
const API = true;
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
// Parked carts. Each user sees their own.
if (!is_post()) {
    json_out(['items' => array_map(function ($h) {
        $h['cart'] = json_decode($h['cart'], true);
        return $h;
    }, rows('SELECT id, label, cart, created_at FROM held_sales WHERE user_id=? ORDER BY id DESC LIMIT 50', [$u['id']]))]);
}
$in = json_in();
if (($in['action'] ?? '') === 'delete') {
    run('DELETE FROM held_sales WHERE id=? AND user_id=?', [(int)($in['id'] ?? 0), $u['id']]);
    json_out(['ok' => true]);
}
$cart = json_encode($in['cart'] ?? null);
if (empty($in['cart']['items']) || strlen($cart) > 60000) json_out(['error' => 'There is nothing to hold.'], 422);
$label = is_string($in['label'] ?? null) && trim($in['label']) !== '' ? mb_substr(trim($in['label']), 0, 100) : 'Walk-in';
tx(function () use ($in, $u, $cart, $label) {
    // Re-holding a recalled cart replaces the old copy.
    if (!empty($in['replaces'])) run('DELETE FROM held_sales WHERE id=? AND user_id=?', [(int)$in['replaces'], $u['id']]);
    insert('held_sales', ['user_id' => $u['id'], 'label' => $label, 'cart' => $cart]);
});
json_out(['ok' => true]);
