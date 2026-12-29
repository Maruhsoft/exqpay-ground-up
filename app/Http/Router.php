<?php

declare(strict_types=1);

namespace Exqpay\\Http;

final class Router
{
    /** @var array<string, callable(Request): Response> */
    private array $routes = [];

    /** @param callable(Request): Response $handler */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable(Request): Response $handler */
    public function add(string $method, string $path, callable $handler): void
    {
        $key = strtoupper($method) . ' ' . $path;
        if (isset($this->routes[$key])) {
            throw new \\LogicException('Duplicate route registration: ' . $key);
        }
        $this->routes[$key] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $key = $request->method . ' ' . $request->path;
        if (!isset($this->routes[$key])) {
            return Response::failure('NOT_FOUND', 'The requested resource was not found.', 404, [], $request->requestId);
        }

        return ($this->routes[$key])($request);
    }
}
