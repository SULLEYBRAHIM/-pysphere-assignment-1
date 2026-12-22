<?php
const API = true;
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
// Medicines by barcode, name or generic name. An exact barcode comes back alone.
function with_images(array $list): array
{
    return array_map(fn($m) => ['image' => med_image($m)] + $m, $list);
}

$q = mb_substr(get('q'), 0, 100);
$cols = 'm.id, m.barcode, m.name, m.generic_name, m.strength, m.form, m.unit, m.image, m.category_id, m.shelf, m.sell_price, m.tax_rate, m.rx_required, '
    . ON_HAND . ' on_hand, (SELECT MIN(b.expiry_date) FROM batches b WHERE b.medicine_id=m.id AND b.qty>0 AND b.expiry_date>CURDATE()) next_expiry';
if (get('ids') !== '') {
    $ids = array_slice(array_values(array_filter(array_map('intval', explode(',', get('ids'))))), 0, 200);
    json_out(['items' => $ids ? with_images(rows("SELECT $cols FROM medicines m WHERE m.active=1 AND m.id IN (" . marks($ids) . ')', $ids)) : []]);
}
if ($q !== '' && ($hit = rows("SELECT $cols FROM medicines m WHERE m.active=1 AND m.barcode=?", [$q]))) {
    json_out(['exact' => true, 'items' => with_images($hit)]);
}
$like = '%' . addcslashes($q, '%_\\') . '%';
json_out(['exact' => false, 'items' => with_images(rows(
    "SELECT $cols FROM medicines m WHERE m.active=1 AND (m.name LIKE ? OR m.generic_name LIKE ?) ORDER BY m.name LIKE ? DESC, m.name, m.strength LIMIT 40",
    [$like, $like, substr($like, 1)]
))]);
