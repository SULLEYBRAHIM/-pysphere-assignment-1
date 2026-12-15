<?php
// Copy this file to config.php and adjust. config.php must never be committed or served.
return [
    'db' => [
        'host'     => '127.0.0.1',
        'port'     => 3306,
        'database' => 'adiebo_yass_union',
        // XAMPP default is root with a blank password. Create a dedicated
        // MySQL user with a strong password for anything beyond a test machine.
        'username' => 'root',
        'password' => '',
    ],
    'app' => [
        'timezone'             => 'Africa/Accra',
        // Show full error details. Keep false on any machine other people use.
        'debug'                => false,
        // Sign users out after this many minutes without activity.
        'session_idle_minutes' => 30,
        // Allow the browser setup wizard (only works while no user accounts exist
        // and only from this computer). Set to false once installed.
        'allow_web_setup'      => true,
    ],
];
