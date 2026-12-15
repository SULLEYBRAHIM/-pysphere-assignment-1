<?php
declare(strict_types=1);

/*
 * Application bootstrap. Loads configuration, registers the autoloader and
 * returns the configured App instance. Used by public/index.php, bin/console.php
 * and the test runner.
 */

define('AYU_ROOT', dirname(__DIR__));
define('AYU_VERSION', '2.1.0');

spl_autoload_register(static function (string $class): void {
    $prefix = 'Ayu\\';
    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = AYU_ROOT . '/src/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

require AYU_ROOT . '/src/helpers.php';

$configFile = AYU_ROOT . '/config.php';
if (!is_file($configFile)) {
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, "config.php is missing. Copy config.example.php to config.php and set the database credentials.\n");
        exit(1);
    }
    http_response_code(500);
    echo '<h1>Configuration required</h1><p>Copy <code>config.example.php</code> to <code>config.php</code> and set the database credentials, then reload this page.</p>';
    exit;
}

$config = require $configFile;
date_default_timezone_set($config['app']['timezone'] ?? 'Africa/Accra');

return new Ayu\Core\App($config);
