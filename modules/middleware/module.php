<?php

declare(strict_types=1);

/**
 * DENOVA Middleware Module
 * Reusable HTTP middleware presets: security headers, request logging, CSRF, and JSON-only checks.
 */

use Denova\Core\Request;
use Denova\Core\Response;

if (!function_exists('SecurityHeadersMiddleware')) {
    /**
     * Attach standard defensive HTTP security headers to every response.
     *
     * @param array<string, string> $overrides
     */
    function SecurityHeadersMiddleware(array $overrides = []): callable
    {
        $defaults = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options' => 'DENY',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
            'X-XSS-Protection' => '0',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=()',
        ];
        $headers = array_replace($defaults, $overrides);

        return static function (Request $request, callable $next) use ($headers): Response {
            $response = $next($request);
            foreach ($headers as $name => $value) {
                if ($value !== '' && $response->getHeader($name) === null) {
                    $response->header($name, $value);
                }
            }
            if ($request->isSecure() && $response->getHeader('Strict-Transport-Security') === null) {
                $response->header('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
            }
            return $response;
        };
    }
}

if (!function_exists('RequestLoggerMiddleware')) {
    /**
     * Log incoming HTTP method, path, response status, and duration via DenovaLog().
     */
    function RequestLoggerMiddleware(string $level = 'INFO'): callable
    {
        return static function (Request $request, callable $next) use ($level): Response {
            $start = hrtime(true);
            $response = $next($request);
            $durationMs = round((hrtime(true) - $start) / 1_000_000, 2);

            DenovaLog(
                sprintf('%s %s -> %d (%.2fms)', $request->method, $request->path, $response->status(), $durationMs),
                $level,
                [
                    'method' => $request->method,
                    'path' => $request->path,
                    'status' => $response->status(),
                    'duration_ms' => $durationMs,
                ]
            );

            return $response;
        };
    }
}

if (!function_exists('CsrfMiddleware')) {
    /**
     * Verify CSRF token on state-changing HTTP methods (POST, PUT, PATCH, DELETE).
     * Reads token from body/query field (default "_csrf") or "X-CSRF-Token" header.
     *
     * @param array<int, string> $exceptPaths Exact paths exempted from CSRF checks (e.g. token API routes)
     */
    function CsrfMiddleware(string $fieldName = '_csrf', array $exceptPaths = []): callable
    {
        $protectedMethods = ['POST', 'PUT', 'PATCH', 'DELETE'];

        return static function (Request $request, callable $next) use ($fieldName, $exceptPaths, $protectedMethods): Response {
            if (!in_array($request->method, $protectedMethods, true)) {
                return $next($request);
            }

            if (in_array($request->path, $exceptPaths, true)) {
                return $next($request);
            }

            $token = $request->input($fieldName);
            if (!is_string($token) || $token === '') {
                $token = $request->header('x-csrf-token');
            }

            if (!VerifyCsrf(is_string($token) ? $token : null)) {
                if ($request->expectsJson()) {
                    return Response::json([
                        'ok' => false,
                        'status' => 419,
                        'message' => 'Invalid or missing CSRF token.',
                    ], 419);
                }
                ShowAlert('Token keamanan CSRF tidak valid atau sudah kedaluwarsa.', 'error');
                return Response::text('419 Invalid CSRF Token', 419);
            }

            return $next($request);
        };
    }
}

if (!function_exists('RequireJsonMiddleware')) {
    /**
     * Reject write requests (POST/PUT/PATCH) that do not declare Content-Type: application/json.
     */
    function RequireJsonMiddleware(): callable
    {
        $writeMethods = ['POST', 'PUT', 'PATCH'];

        return static function (Request $request, callable $next) use ($writeMethods): Response {
            if (!in_array($request->method, $writeMethods, true)) {
                return $next($request);
            }

            $contentType = strtolower($request->header('content-type', '') ?? '');
            if (!str_contains($contentType, 'application/json')) {
                return Response::json([
                    'ok' => false,
                    'status' => 415,
                    'message' => 'Content-Type must be application/json.',
                ], 415);
            }

            return $next($request);
        };
    }
}
