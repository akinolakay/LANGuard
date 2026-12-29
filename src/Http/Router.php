<?php
declare(strict_types=1);

namespace LANGuard\Http;

final class Router
{
    /** @var array<string, callable(Request): Response> */
    private array $routes = [];

    /** @param callable(Request): Response $handler */
    public function get(string $path, callable $handler): void
    {
        $this->routes['GET ' . $path] = $handler;
    }

    /** @param callable(Request): Response $handler */
    public function post(string $path, callable $handler): void
    {
        $this->routes['POST ' . $path] = $handler;
    }

    public function dispatch(Request $request): Response
    {
        $handler = $this->routes[$request->method . ' ' . $request->path] ?? null;
        if ($handler === null) {
            foreach ($this->routes as $route => $_handler) {
                if (str_ends_with($route, ' ' . $request->path)) {
                    return Response::json(['error' => 'method_not_allowed'], 405);
                }
            }
            return Response::json(['error' => 'not_found'], 404);
        }

        return $handler($request);
    }
}
