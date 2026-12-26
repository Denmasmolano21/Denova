<?php

declare(strict_types=1);

/**
 * DENOVA API Handler Module
 * Provides standardized JSON response envelopes, pagination, CORS, and rate limiting middleware.
 */

use Denova\Core\Request;
use Denova\Core\Response;

if (!function_exists('ApiSuccess')) {
    /**
     * Send a standardized success JSON response envelope.
     *
     * @param array<string, mixed> $meta
     * @param array<string, string> $headers
     */
    function ApiSuccess(mixed $data = null, string $message = 'OK', int $status = 200, array $meta = [], array $headers = []): Response
    {
        $payload = [
            'ok' => true,
            'message' => $message,
            'data' => $data,
        ];
        if ($meta !== []) {
            $payload['meta'] = $meta;
        }
        return JsonResponse($payload, $status, $headers);
    }
}

if (!function_exists('ApiError')) {
    /**
     * Send a standardized error JSON response envelope.
     *
     * @param array<string, mixed> $errors
     * @param array<string, string> $headers
     */
    function ApiError(string $message, int $status = 400, array $errors = [], array $headers = []): Response
    {
        $payload = [
            'ok' => false,
            'status' => $status,
            'message' => $message,
        ];
        if ($errors !== []) {
            $payload['errors'] = $errors;
        }
        return JsonResponse($payload, $status, $headers);
    }
}

if (!function_exists('ApiPaginate')) {
    /**
     * Build a paginated JSON response envelope from a slice of items and total count.
     *
     * @param array<int, mixed> $items
     */
    function ApiPaginate(array $items, int $total, int $page = 1, int $perPage = 15, string $message = 'OK'): Response
    {
        $safePage = max(1, $page);
        $safePerPage = max(1, $perPage);
        $totalPages = max(1, (int) ceil($total / $safePerPage));

        return ApiSuccess($items, $message, 200, [
            'page' => $safePage,
            'per_page' => $safePerPage,
            'total' => max(0, $total),
            'total_pages' => $totalPages,
            'has_next' => $safePage < $totalPages,
            'has_prev' => $safePage > 1,
        ]);
    }
}

if (!function_exists('ApiCorsMiddleware')) {
    /**
     * Create a CORS middleware with explicit allowed origins, methods, and headers.
     *
     * @param array<int, string> $allowedOrigins
     * @param array<int, string> $allowedMethods
     * @param array<int, string> $allowedHeaders
     */
    function ApiCorsMiddleware(
        array $allowedOrigins = ['*'],
        array $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        array $allowedHeaders = ['Content-Type', 'Authorization', 'X-Requested-With'],
        bool $allowCredentials = false
    ): callable {
        return static function (Request $request, callable $next) use (
            $allowedOrigins,
            $allowedMethods,
            $allowedHeaders,
            $allowCredentials
        ): Response {
            $origin = $request->header('origin', '') ?? '';
            $allowOriginHeader = null;

            if (in_array('*', $allowedOrigins, true) && !$allowCredentials) {
                $allowOriginHeader = '*';
            } elseif ($origin !== '' && in_array($origin, $allowedOrigins, true)) {
                $allowOriginHeader = $origin;
            }

            $applyHeaders = static function (Response $response) use (
                $allowOriginHeader,
                $allowedMethods,
                $allowedHeaders,
                $allowCredentials
            ): Response {
                if ($allowOriginHeader !== null) {
                    $response->header('Access-Control-Allow-Origin', $allowOriginHeader);
                    if ($allowOriginHeader !== '*') {
                        $response->header('Vary', 'Origin');
                    }
                }
                $response->header('Access-Control-Allow-Methods', implode(', ', $allowedMethods));
                $response->header('Access-Control-Allow-Headers', implode(', ', $allowedHeaders));
                if ($allowCredentials && $allowOriginHeader !== null && $allowOriginHeader !== '*') {
                    $response->header('Access-Control-Allow-Credentials', 'true');
                }
                return $response;
            };

            if ($request->method === 'OPTIONS') {
                return $applyHeaders(new Response('', 204));
            }

            return $applyHeaders($next($request));
        };
    }
}

if (!function_exists('ApiRateLimitStore')) {
    /**
     * Internal in-memory rate limit bucket store (resettable in tests).
     *
     * @return array<string, array{count: int, reset_at: int}>
     */
    function &ApiRateLimitStore(bool $clear = false): array
    {
        static $buckets = [];
        if ($clear) {
            $buckets = [];
        }
        return $buckets;
    }
}

if (!function_exists('ApiRateLimitReset')) {
    function ApiRateLimitReset(): void
    {
        ApiRateLimitStore(true);
    }
}

if (!function_exists('ApiRateLimitMiddleware')) {
    /**
     * Lightweight fixed-window rate limiter middleware (uses Cache module if active, otherwise memory).
     */
    function ApiRateLimitMiddleware(int $maxRequests = 60, int $windowSeconds = 60, ?string $keyPrefix = 'rl:'): callable
    {
        if ($maxRequests < 1 || $windowSeconds < 1) {
            throw new InvalidArgumentException('Rate limit maxRequests and windowSeconds must be >= 1.');
        }

        return static function (Request $request, callable $next) use ($maxRequests, $windowSeconds, $keyPrefix): Response {
            $clientIp = $request->server['REMOTE_ADDR'] ?? '127.0.0.1';
            $bucketKey = $keyPrefix . hash('sha256', $clientIp . '|' . $request->method . '|' . $request->path);
            $now = time();

            $buckets = &ApiRateLimitStore();
            if (!isset($buckets[$bucketKey]) || $now >= $buckets[$bucketKey]['reset_at']) {
                $buckets[$bucketKey] = [
                    'count' => 0,
                    'reset_at' => $now + $windowSeconds,
                ];
            }

            $buckets[$bucketKey]['count']++;
            $count = $buckets[$bucketKey]['count'];
            $remaining = max(0, $maxRequests - $count);
            $retryAfter = max(1, $buckets[$bucketKey]['reset_at'] - $now);

            if ($count > $maxRequests) {
                return Response::json([
                    'ok' => false,
                    'status' => 429,
                    'message' => 'Too Many Requests. Silakan coba lagi beberapa saat.',
                    'retry_after' => $retryAfter,
                ], 429, [
                    'Retry-After' => (string) $retryAfter,
                    'X-RateLimit-Limit' => (string) $maxRequests,
                    'X-RateLimit-Remaining' => '0',
                ]);
            }

            $response = $next($request);
            $response->header('X-RateLimit-Limit', (string) $maxRequests);
            $response->header('X-RateLimit-Remaining', (string) $remaining);
            return $response;
        };
    }
}
