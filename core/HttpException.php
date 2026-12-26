<?php

declare(strict_types=1);

namespace Denova\Core;

use RuntimeException;
use Throwable;

/**
 * Exception representing an intentional HTTP error response (e.g. 400, 403, 404).
 */
class HttpException extends RuntimeException
{
    public function __construct(
        public readonly int $statusCode,
        string $message = '',
        ?Throwable $previous = null
    ) {
        parent::__construct($message !== '' ? $message : "HTTP Error {$statusCode}", $statusCode, $previous);
    }
}
