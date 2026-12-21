<?php
// Saves one or more roster cells. POST JSON: {"cells":[{"staff_id":1,"date":"2026-12-01","code":"M"}]}
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json');

function fail(int $status, string $msg): void
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

if (!current_user()) { fail(401, 'Your session has ended. Sign in again.'); }
if (!is_admin()) { fail(403, 'Only the in-charge can edit the roster.'); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { fail(405, 'POST only'); }
if (!hash_equals(csrf_token(), (string)($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''))) { fail(400, 'Bad form token. Reload the page.'); }

$body  = json_decode(file_get_contents('php://input'), true);
$cells = $body['cells'] ?? null;
if (!is_array($cells) || !$cells || count($cells) > 500) { fail(422, 'No cells sent.'); }

$types = shift_types();
$staffIds = array_map('intval', array_column(q('SELECT id FROM staff')->fetchAll(), 'id'));
$clean = [];
foreach ($cells as $c) {
    $sid  = (int)($c['staff_id'] ?? 0);
    $date = (string)($c['date'] ?? '');
    $code = strtoupper(trim((string)($c['code'] ?? '')));
    $dt = DateTime::createFromFormat('!Y-m-d', $date);
    if (!in_array($sid, $staffIds, true)) { fail(422, 'Unknown staff member.'); }
    if (!$dt || $dt->format('Y-m-d') !== $date) { fail(422, 'Bad date.'); }
    if ($code !== '' && !isset($types[$code])) { fail(422, "Unknown shift code $code."); }
    $clean[] = [$sid, $date, $code];
}

$db = db();
$db->beginTransaction();
foreach ($clean as [$sid, $date, $code]) {
    set_entry($sid, $date, $code === '' ? null : $code);
}
$db->commit();
audit('roster_edit', count($clean) . ' cell(s): ' . implode(', ', array_map(fn($c) => "s{$c[0]} {$c[1]}=" . ($c[2] ?: '∅'), array_slice($clean, 0, 15))));
echo json_encode(['ok' => true, 'saved' => count($clean)]);
