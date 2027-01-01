<?php

declare(strict_types=1);

use Exqpay\Http\Request;
use Exqpay\Http\RequestTooLargeException;
use Exqpay\Http\Response;
use Exqpay\Http\Router;

require dirname(__DIR__) . '/vendor/autoload.php';

$router = new Router();

$router->get('/api/v1/health', static function (Request $request): Response {
    return Response::success([
        'status' => 'ok',
        'service' => 'exqpay-v2',
        'api_version' => 'v1',
    ], 200, $request->requestId);
});

return static function (Request $request) use ($router): Response {
    try {
        return $router->dispatch($request);
    } catch (Throwable $exception) {
        error_log(sprintf(
            '[exqpay-v2] request_id=%s exception=%s message=%s',
            $request->requestId,
            $exception::class,
            $exception->getMessage()
        ));

        return Response::failure(
            'INTERNAL_ERROR',
            'The request could not be completed.',
            500,
            [],
            $request->requestId
        );
    }
};
