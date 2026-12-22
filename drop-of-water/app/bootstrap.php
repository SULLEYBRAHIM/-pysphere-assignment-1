<?php
/** Shared start-up for the web front controller, the cron scripts and the tests. */
declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';
require BASE_PATH . '/app/helpers.php';

mb_internal_encoding('UTF-8');
error_reporting(E_ALL);
ini_set('log_errors', '1');
ini_set('error_log', BASE_PATH . '/storage/logs/php-error.log');
ini_set('display_errors', App\Core\Config::get('debug') ? '1' : '0');

// Ghana time until the settings table says otherwise.
date_default_timezone_set('Africa/Accra');
