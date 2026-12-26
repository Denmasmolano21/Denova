<?php

declare(strict_types=1);

namespace Denova\Core;

use InvalidArgumentException;

/**
 * Lightweight HTTP router supporting static paths, {param} segments, and 404/405 detection.
 */
class Router
{
    private const SUPPORTED_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD', 'ANY'];

    /**
     * @var array<int, array{
     *     method: string,
     *     pattern: string,
     *     regex: string,
     *     paramNames: array<int, string>,
     *     handler: callable,
     *     middlewares: array<int, callable>
     * }>
     */
    private array $routes = [];

    /**
     * Register a route for an HTTP method and path pattern.
     *
     * @param array<int, callable> $middlewares
     */
    public function add(string $method, string $pattern, callable $handler, array $middlewares = []): void
    {
        $method = strtoupper(trim($method));
        if (!in_array($method, self::SUPPORTED_METHODS, true)) {
            throw new InvalidArgumentException("Unsupported HTTP method: {$method}");
        }

        $normalized = Request::normalizePath($pattern);
        $paramNames = [];
        $quoted = preg_quote($normalized, '#');
        $regexBody = preg_replace_callback('/\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\}/', static function (array $matches) use (&$paramNames): string {
            $paramNames[] = $matches[1];
            return '([^/]+)';
        }, $quoted);

        if ($regexBody === null) {
            throw new InvalidArgumentException("Failed to compile route pattern: {$pattern}");
        }

        $this->routes[] = [
            'method' => $method,
            'pattern' => $normalized,
            'regex' => '#^' . $regexBody . '$#',
            'paramNames' => $paramNames,
            'handler' => $handler,
            'middlewares' => $middlewares,
        ];
    }

    /**
     * Match a request against registered routes.
     *
     * Returns:
     * - ['status' => 'found', 'handler' => callable, 'params' => array, 'middlewares' => array]
     * - ['status' => 'method_not_allowed', 'allowed' => string[]]
     * - ['status' => 'not_found']
     *
     * @return array<string, mixed>
     */
    public function match(string $method, string $path): array
    {
        $method = strtoupper($method);
        $normalized = Request::normalizePath($path);
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $normalized, $matches) !== 1) {
                continue;
            }

            if ($route['method'] === 'ANY' || $route['method'] === $method || ($method === 'HEAD' && $route['method'] === 'GET')) {
                $params = [];
                foreach ($route['paramNames'] as $index => $name) {
                    $params[$name] = urldecode($matches[$index + 1]);
                }

                return [
                    'status' => 'found',
                    'handler' => $route['handler'],
                    'params' => $params,
                    'middlewares' => $route['middlewares'],
                    'pattern' => $route['pattern'],
                ];
            }

            $allowedMethods[] = $route['method'];
        }

        if ($allowedMethods !== []) {
            return [
                'status' => 'method_not_allowed',
                'allowed' => array_values(array_unique($allowedMethods)),
            ];
        }

        return ['status' => 'not_found'];
    }

    /**
     * @return array<int, array{method: string, pattern: string}>
     */
    public function list(): array
    {
        $result = [];
        foreach ($this->routes as $route) {
            $result[] = [
                'method' => $route['method'],
                'pattern' => $route['pattern'],
            ];
        }
        return $result;
    }

    public function clear(): void
    {
        $this->routes = [];
    }
}
