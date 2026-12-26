<?php

declare(strict_types=1);

namespace Denova\Core;

use InvalidArgumentException;

/**
 * Lightweight HTTP router supporting static paths, {param} segments,
 * route groups, controller bindings, and 404/405 detection.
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

    /** @var array<int, array{prefix: string, middlewares: array<int, callable>}> */
    private array $groupStack = [];

    /**
     * Group routes under a shared URL prefix and optional middleware stack.
     * Supports nested groups and restores stack state even if $callback throws.
     *
     * @param array<int, callable>|callable $middlewaresOrCallback
     */
    public function group(string $prefix, array|callable $middlewaresOrCallback, ?callable $callback = null): void
    {
        if (is_array($middlewaresOrCallback)) {
            $middlewares = $middlewaresOrCallback;
            $groupCallback = $callback;
            if ($groupCallback === null) {
                throw new InvalidArgumentException('Router::group() requires a callback function.');
            }
        } else {
            $middlewares = [];
            $groupCallback = $middlewaresOrCallback;
        }

        $this->groupStack[] = [
            'prefix' => trim($prefix),
            'middlewares' => $middlewares,
        ];

        try {
            $groupCallback($this);
        } finally {
            array_pop($this->groupStack);
        }
    }

    /**
     * Register a route for an HTTP method and path pattern.
     * Accepts closures/callables or [ControllerClass::class, 'method'] tuples.
     *
     * @param callable|array{0: class-string|object, 1: string} $handler
     * @param array<int, callable> $middlewares
     */
    public function add(string $method, string $pathPattern, callable|array $handler, array $middlewares = []): void
    {
        $method = strtoupper(trim($method));
        if (!in_array($method, self::SUPPORTED_METHODS, true)) {
            throw new InvalidArgumentException("Unsupported HTTP method: {$method}");
        }

        $fullPattern = $this->applyGroupPrefix($pathPattern);
        $normalized = Request::normalizePath($fullPattern);
        $paramNames = [];
        $quoted = preg_quote($normalized, '#');
        $regexBody = preg_replace_callback('/\\\{([a-zA-Z_][a-zA-Z0-9_]*)\\\}/', static function (array $matches) use (&$paramNames): string {
            $paramNames[] = $matches[1];
            return '([^/]+)';
        }, $quoted);

        if ($regexBody === null) {
            throw new InvalidArgumentException("Failed to compile route pattern: {$pathPattern}");
        }

        $resolvedHandler = $this->resolveHandler($handler);
        $mergedMiddlewares = $this->mergeGroupMiddlewares($middlewares);

        $this->routes[] = [
            'method' => $method,
            'pattern' => $normalized,
            'regex' => '#^' . $regexBody . '$#',
            'paramNames' => $paramNames,
            'handler' => $resolvedHandler,
            'middlewares' => $mergedMiddlewares,
        ];
    }

    /**
     * Resolve a callable or [ControllerClass::class, 'method'] array into an executable callable.
     * Non-static controller classes are instantiated lazily when the route is dispatched.
     *
     * @param callable|array{0: class-string|object, 1: string} $handler
     */
    private function resolveHandler(callable|array $handler): callable
    {
        if (is_array($handler)) {
            if (count($handler) !== 2 || !isset($handler[0], $handler[1]) || !is_string($handler[1])) {
                throw new InvalidArgumentException('Controller route handler must be [ClassName::class, "method"] or [object, "method"].');
            }

            [$target, $method] = $handler;
            if (is_object($target)) {
                if (!method_exists($target, $method) || !is_callable([$target, $method])) {
                    throw new InvalidArgumentException(
                        sprintf('Controller method %s::%s() is not callable.', $target::class, $method)
                    );
                }
                return [$target, $method];
            }

            if (!is_string($target) || !class_exists($target)) {
                throw new InvalidArgumentException("Controller class '{$target}' was not found.");
            }

            if (!method_exists($target, $method)) {
                throw new InvalidArgumentException("Controller method {$target}::{$method}() does not exist.");
            }

            $reflection = new \ReflectionMethod($target, $method);
            if (!$reflection->isPublic()) {
                throw new InvalidArgumentException("Controller method {$target}::{$method}() must be public.");
            }

            if ($reflection->isStatic()) {
                return [$target, $method];
            }

            return static function (Request $request) use ($target, $method): mixed {
                $controller = new $target();
                return $controller->{$method}($request);
            };
        }

        return $handler;
    }

    private function applyGroupPrefix(string $pattern): string
    {
        $parts = [];
        foreach ($this->groupStack as $group) {
            $trimmed = trim($group['prefix'], '/');
            if ($trimmed !== '') {
                $parts[] = $trimmed;
            }
        }

        $leaf = trim($pattern, '/');
        if ($leaf !== '') {
            $parts[] = $leaf;
        }

        return '/' . implode('/', $parts);
    }

    /**
     * @param array<int, callable> $routeMiddlewares
     * @return array<int, callable>
     */
    private function mergeGroupMiddlewares(array $routeMiddlewares): array
    {
        $merged = [];
        foreach ($this->groupStack as $group) {
            foreach ($group['middlewares'] as $mw) {
                $merged[] = $mw;
            }
        }
        return array_merge($merged, $routeMiddlewares);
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
