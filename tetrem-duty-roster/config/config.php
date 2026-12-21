<?php
// Database connection settings. On XAMPP/WAMP the defaults are usually user "root" with an empty password.
define('DB_HOST', getenv('DB_HOST') ?: '127.0.0.1');
define('DB_PORT', getenv('DB_PORT') ?: '3306');
define('DB_NAME', getenv('DB_NAME') ?: 'tetrem_roster');
define('DB_USER', getenv('DB_USER') ?: 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');

define('APP_NAME', 'Tetrem Duty Roster');
define('APP_TIMEZONE', 'Africa/Accra');
