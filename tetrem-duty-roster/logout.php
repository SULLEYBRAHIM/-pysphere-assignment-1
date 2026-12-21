<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) { audit('logout', 'Signed out'); }
$_SESSION = [];
session_destroy();
redirect('login.php');
