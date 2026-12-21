<?php
require __DIR__ . '/includes/bootstrap.php';
if (is_post()) {
    if (user()) audit('logout');
    $_SESSION = [];
    session_destroy();
}
redirect('login.php');
