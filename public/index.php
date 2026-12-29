<?php

declare(strict_types=1);

use Exqpay\\Http\\Request;

$handler = require dirname(__DIR__) . '/bootstrap/app.php';
$response = $handler(Request::fromGlobals());
$response->send();
