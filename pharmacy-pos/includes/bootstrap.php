<?php
// Loaded first by every page.
require __DIR__ . '/helpers.php';
require __DIR__ . '/db.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/layout.php';
require __DIR__ . '/sales.php';
require __DIR__ . '/stock.php';
require __DIR__ . '/images.php';

date_default_timezone_set(config()['timezone']);
ini_set('display_errors', config()['debug'] ? '1' : '0');

if (PHP_SAPI !== 'cli') {
    header("Content-Security-Policy: default-src 'self'; style-src 'self' 'unsafe-inline'; img-src 'self' blob:; frame-ancestors 'none'; form-action 'self'; base-uri 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Cache-Control: no-store');

    session_name('pharmacy_pos');
    session_set_cookie_params([
        'httponly' => true, 'samesite' => 'Lax', 'path' => '/',
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    ini_set('session.use_strict_mode', '1');
    session_start();
}

set_exception_handler(function (Throwable $ex) {
    error_log((string)$ex);
    if (!headers_sent()) http_response_code(500);
    $msg = 'Something went wrong. The details are in the PHP error log.';
    if ($ex instanceof PDOException && in_array((int)$ex->getCode(), [1045, 1049, 2002], true)) {
        $msg = 'Cannot reach the database. Check that MySQL is running, that database/pharmacy_pos.sql is imported, and the login in config.local.php.';
    }
    if (config()['debug']) $msg .= ' ' . $ex->getMessage();
    if (defined('API')) json_out(['error' => $msg], 500);
    echo PHP_SAPI === 'cli' ? $ex . "\n" : '<p style="font:16px sans-serif;padding:2rem">' . e($msg) . '</p>';
    exit(1);
});

function json_out(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

function json_in(): array
{
    $d = json_decode(file_get_contents('php://input'), true);
    if (!is_array($d)) json_out(['error' => 'Bad request.'], 400);
    return $d;
}
