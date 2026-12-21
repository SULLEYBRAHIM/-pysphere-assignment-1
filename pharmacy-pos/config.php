<?php
// Defaults match a stock XAMPP install. Put real credentials in
// config.local.php (git-ignored), which overrides any of these keys.
$config = [
    'db_host' => getenv('DB_HOST') ?: '127.0.0.1',
    'db_port' => getenv('DB_PORT') ?: '3306',
    'db_name' => getenv('DB_NAME') ?: 'pharmacy_pos',
    'db_user' => getenv('DB_USER') ?: 'root',
    'db_pass' => getenv('DB_PASS') ?: '',
    'timezone' => getenv('APP_TZ') ?: 'UTC',
    'debug' => false,
];
if (is_file(__DIR__ . '/config.local.php')) {
    $config = array_merge($config, require __DIR__ . '/config.local.php');
}
// tests/run.php sets this so it can never touch the real database.
if (defined('TEST_DB')) $config['db_name'] .= '_test';
return $config;
