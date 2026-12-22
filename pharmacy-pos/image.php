<?php
require __DIR__ . '/includes/bootstrap.php';
// The drawn picture for a medicine that has no photo.
if (!user()) { http_response_code(403); exit; }
session_write_close(); // many of these load at once; don't queue on the session lock
$m = row('SELECT id, name, strength, form, unit, category_id FROM medicines WHERE id=?', [(int)get('id')]);
if (!$m) { http_response_code(404); exit; }
header('Content-Type: image/svg+xml');
header('Cache-Control: private, max-age=604800'); // the URL changes with the drawing
echo med_svg($m);
