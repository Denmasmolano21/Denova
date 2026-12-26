<?php

declare(strict_types=1);

namespace Denova\Core;

use InvalidArgumentException;

/**
 * HTTP response container supporting HTML, plain text, JSON, and safe redirects.
 */
class Response
{
    private int $status;

    /** @var array<string, string> */
    private array $headers;

    private string $body;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(string $body = '', int $status = 200, array $headers = [])
    {
        $this->body = $body;
        $this->status = $status;
        $this->headers = [];

        foreach ($headers as $name => $value) {
            $this->header($name, $value);
        }
    }

    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] ??= 'text/html; charset=UTF-8';
        return new self($html, $status, $headers);
    }

    public static function text(string $text, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] ??= 'text/plain; charset=UTF-8';
        return new self($text, $status, $headers);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $headers['Content-Type'] ??= 'application/json; charset=UTF-8';
        return new self($encoded, $status, $headers);
    }

    /**
     * Build a safe redirect response.
     * Rejects CRLF characters, dangerous schemes, and external URLs unless $allowExternal is true.
     */
    public static function redirect(string $url, int $status = 302, bool $allowExternal = false): self
    {
        $url = trim($url);

        if ($url === '' || preg_match('/[\r\n\0]/', $url) === 1) {
            throw new InvalidArgumentException('Invalid redirect URL.');
        }

        if ($status < 300 || $status > 399) {
            throw new InvalidArgumentException("Invalid redirect status code: {$status}. Expected 3xx.");
        }

        $isRelative = str_starts_with($url, '/') && !str_starts_with($url, '//');
        if (!$isRelative) {
            $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));
            $host = parse_url($url, PHP_URL_HOST);

            if (!in_array($scheme, ['http', 'https'], true) || !is_string($host) || $host === '') {
                throw new InvalidArgumentException("Unsafe or invalid redirect URL: {$url}");
            }

            if (!$allowExternal) {
                throw new InvalidArgumentException(
                    "External redirect blocked by default: {$url}. Pass allowExternal=true if intentional."
                );
            }
        }

        return new self('', $status, ['Location' => $url]);
    }

    public function status(?int $code = null): int
    {
        if ($code !== null) {
            $this->status = $code;
        }
        return $this->status;
    }

    public function body(?string $content = null): string
    {
        if ($content !== null) {
            $this->body = $content;
        }
        return $this->body;
    }

    public function header(string $name, string $value): self
    {
        if (preg_match('/[\r\n\0]/', $name . $value) === 1) {
            throw new InvalidArgumentException('Header name and value must not contain CR, LF, or NUL bytes.');
        }
        $this->headers[$name] = $value;
        return $this;
    }

    /**
     * Retrieve a header value (case-insensitive).
     */
    public function getHeader(string $name, ?string $default = null): ?string
    {
        $needle = strtolower($name);
        foreach ($this->headers as $key => $value) {
            if (strtolower($key) === $needle) {
                return $value;
            }
        }
        return $default;
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return $this->headers;
    }

    /**
     * Emit the HTTP status, headers, and body to the SAPI output.
     */
    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);
            foreach ($this->headers as $name => $value) {
                header("{$name}: {$value}", true);
            }
        }

        echo $this->body;
    }
}
