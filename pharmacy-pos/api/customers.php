<?php
const API = true;
require __DIR__ . '/../includes/bootstrap.php';
$u = require_login();
$like = '%' . addcslashes(mb_substr(get('q'), 0, 100), '%_\\') . '%';
json_out(['items' => rows('SELECT id, name, phone, allergies FROM customers WHERE active=1 AND (name LIKE ? OR phone LIKE ?) ORDER BY name LIMIT 8', [$like, $like])]);
