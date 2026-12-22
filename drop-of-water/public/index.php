<?php
/** Front controller: every page request enters here. */
declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
App\Core\App::run();
