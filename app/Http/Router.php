<?php

declare(strict_types=1);

namespace Exqpay\Http;

final class Router
{
    /** @var array<string, array<string, callable(Request): Response>> */
    private array $routes = [];

    /** @param callable(Request): Response $handler */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable(Request): Response $handler */
    public function add(string $method, string $path, callable $handler): void
    {
        $method = strtoupper($method);
        $path = Request::fromValues('GET', $path)->path;

        if (isset($this->routes[$path][$method])) {
            throw new \LogicException('Duplicate route registration: ' . $method . ' ' . $path);
        }

        $this->routes[$path][$method] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $pathRoutes = $this->routes[$request->path] ?? null;
        if ($pathRoutes === null) {
            return Response::failure('NOT_FOUND', 'The requested resource was not found.', 404, [], $request->requestId);
        }

        $handler = $pathRoutes[$request->method] ?? null;
        if ($handler === null) {
            $allowed = array_keys($pathRoutes);
            if (in_array('GET', $allowed, true)) {
                $allowed[] = 'HEAD';
            }
            $allowed[] = 'OPTIONS';
            $allowed = array_values(array_unique($allowed));

            if ($request->method === 'OPTIONS') {
                return Response::json(['success' => true, 'data' => null], 204, [
                    'Allow' => implode(', ', $allowed),
                ]);
            }

            return Response::failure(
                'METHOD_NOT_ALLOWED',
                'The HTTP method is not supported for this resource.',
                405,
                [],
                $request->requestId,
                ['Allow' => implode(', ', $allowed)]
            );
        }

        return $handler($request);
    }
}
