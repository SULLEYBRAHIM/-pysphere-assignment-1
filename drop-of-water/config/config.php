<?php
/**
 * Default configuration for a stock XAMPP install (root, no password).
 *
 * To change anything, create config/config.local.php returning an array with
 * only the keys you want to override. That file is never overwritten by
 * updates and is ignored by git, so passwords stay out of source control.
 */
$defaults = [
    'debug'       => false,               // true shows PHP errors in the browser; never on a live site
    'db_host'     => '127.0.0.1',
    'db_port'     => 3306,
    'db_name'     => 'drop_of_water_db',
    'db_user'     => 'root',
    'db_password' => '',
    'session_absolute_hours' => 12,       // sign-in lasts at most this long, active or not
    'login_max_attempts'     => 5,        // failures per username ...
    'login_max_per_ip'       => 25,       // ... or per address ...
    'login_lock_minutes'     => 15,       // ... inside this window
    'max_upload_bytes'       => 2 * 1024 * 1024,
];
$local = __DIR__ . '/config.local.php';
$config = is_file($local) ? array_merge($defaults, (array) require $local) : $defaults;

// Environment variables win over both files; the automated tests use them.
foreach (['db_host', 'db_port', 'db_name', 'db_user', 'db_password'] as $key) {
    $value = getenv('DOW_' . strtoupper($key));
    if ($value !== false) {
        $config[$key] = $value;
    }
}
return $config;
