<?php

declare(strict_types=1);

use Exqpay\Http\Request;
use Exqpay\Http\RequestTooLargeException;
use Exqpay\Http\Response;

$handler = require dirname(__DIR__) . '/bootstrap/app.php';

try {
    $request = Request::fromGlobals();
    $response = $handler($request);
} catch (RequestTooLargeException) {
    $response = Response::failure(
        'REQUEST_TOO_LARGE',
        'The request body exceeds the allowed size.',
        413
    );
} catch (InvalidArgumentException) {
    $response = Response::failure(
        'INVALID_REQUEST',
        'The request could not be parsed.',
        400
    );
}

$response->send();
