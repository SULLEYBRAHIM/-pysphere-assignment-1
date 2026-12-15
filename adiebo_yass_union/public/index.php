<?php
declare(strict_types=1);

/** @var Ayu\Core\App $app */
$app = require dirname(__DIR__) . '/src/bootstrap.php';
$app->handle(Ayu\Core\Request::fromGlobals());
