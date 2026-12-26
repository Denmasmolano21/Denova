<?php

declare(strict_types=1);

namespace Denova\Core;

/**
 * Immutable-friendly representation of an incoming HTTP request.
 */
class Request
{
    public readonly string $method;
    public readonly string $path;

    /** @var array<string, mixed> */
    public readonly array $query;

    /** @var array<string, mixed> */
    public readonly array $body;

    /** @var array<string, string> */
    public readonly array $headers;

    /** @var array<string, string> */
    public readonly array $cookies;

    /** @var array<string, string> */
    public readonly array $server;

    /** @var array<string, string> */
    private array $params = [];

    /** @var array<string, mixed> */
    private array $attributes = [];

    /**
     * @param array<string, mixed>  $query
     * @param array<string, mixed>  $body
     * @param array<string, string> $headers
     * @param array<string, string> $cookies
     * @param array<string, string> $server
     */
    public function __construct(
        string $method,
        string $uri,
        array $query = [],
        array $body = [],
        array $headers = [],
        array $cookies = [],
        array $server = [],
        public readonly string $rawBody = ''
    ) {
        $this->method = strtoupper($method);
        $this->path = self::normalizePath($uri);
        $this->query = $query;
        $this->body = $body;

        $normalizedHeaders = [];
        foreach ($headers as $name => $value) {
            $normalizedHeaders[strtolower((string) $name)] = (string) $value;
        }
        $this->headers = $normalizedHeaders;
        $this->cookies = $cookies;
        $this->server = $server;
    }

    /**
     * Build a Request instance from PHP superglobals.
     */
    public static function fromGlobals(): self
    {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $rawBody = file_get_contents('php://input');
        $rawBody = $rawBody === false ? '' : $rawBody;

        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', substr($key, 5));
                $headers[strtolower($name)] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $headers[strtolower(str_replace('_', '-', $key))] = $value;
            }
        }

        $body = $_POST;
        $contentType = strtolower($headers['content-type'] ?? '');
        if ($body === [] && $rawBody !== '' && str_contains($contentType, 'application/json')) {
            $decoded = json_decode($rawBody, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        $server = [];
        foreach ($_SERVER as $k => $v) {
            if (is_string($v)) {
                $server[(string) $k] = $v;
            }
        }

        $cookies = [];
        foreach ($_COOKIE as $k => $v) {
            if (is_string($v)) {
                $cookies[(string) $k] = $v;
            }
        }

        return new self($method, $uri, $_GET, $body, $headers, $cookies, $server, $rawBody);
    }

    /**
     * Normalize a URI or path to a clean leading-slash path without trailing slash (except "/").
     */
    public static function normalizePath(string $uri): string
    {
        $path = parse_url($uri, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return '/';
        }
        $path = '/' . ltrim($path, '/');
        if ($path !== '/') {
            $path = rtrim($path, '/');
        }
        return $path === '' ? '/' : $path;
    }

    /**
     * Return a copy of this request with route parameters attached.
     *
     * @param array<string, string> $params
     */
    public function withParams(array $params): self
    {
        $clone = clone $this;
        $clone->params = $params;
        return $clone;
    }

    /**
     * Get a route parameter by name.
     */
    public function param(string $key, ?string $default = null): ?string
    {
        return $this->params[$key] ?? $default;
    }

    /**
     * Get all route parameters.
     *
     * @return array<string, string>
     */
    public function params(): array
    {
        return $this->params;
    }

    /**
     * Get an input value from POST/JSON body first, falling back to query parameters.
     */
    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->body)) {
            return $this->body[$key];
        }
        if (array_key_exists($key, $this->query)) {
            return $this->query[$key];
        }
        return $default;
    }

    /**
     * Return all input values merged from query and body (body takes precedence).
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->query, $this->body);
    }

    /**
     * Get a request header (case-insensitive).
     */
    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /**
     * Check whether the client expects a JSON response.
     */
    public function expectsJson(): bool
    {
        $accept = strtolower($this->header('accept', '') ?? '');
        $contentType = strtolower($this->header('content-type', '') ?? '');
        return str_contains($accept, 'application/json')
            || str_contains($contentType, 'application/json')
            || strtolower($this->header('x-requested-with', '') ?? '') === 'xmlhttprequest';
    }

    /**
     * Return true when the request came over HTTPS.
     */
    public function isSecure(): bool
    {
        $https = strtolower($this->server['HTTPS'] ?? '');
        return $https !== '' && $https !== 'off';
    }

    /**
     * Attach custom request-scoped metadata (e.g. from middleware).
     */
    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    /**
     * Retrieve custom request-scoped metadata.
     */
    public function getAttribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }
}
