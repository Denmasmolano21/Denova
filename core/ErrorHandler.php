<?php

declare(strict_types=1);

namespace Denova\Core;

use ErrorException;
use Throwable;

/**
 * Converts PHP errors/exceptions into safe HTTP responses while logging details.
 */
class ErrorHandler
{
    private Logger $logger;
    private bool $debug;

    /** @var array<int, callable> */
    private array $listeners = [];

    public function __construct(Logger $logger, bool $debug = false)
    {
        $this->logger = $logger;
        $this->debug = $debug;
    }

    public function setDebug(bool $debug): void
    {
        $this->debug = $debug;
    }

    public function addListener(callable $listener): void
    {
        $this->listeners[] = $listener;
    }

    /**
     * Register PHP error and exception handlers.
     */
    public function register(): void
    {
        set_error_handler(function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        set_exception_handler(function (Throwable $e): void {
            $response = $this->handleException($e, Request::fromGlobals());
            $response->send();
        });
    }

    /**
     * Handle an exception: log it, trigger listeners, and return a safe Response.
     */
    public function handleException(Throwable $e, ?Request $request = null): Response
    {
        $this->logger->log($e->getMessage(), 'ERROR', [
            'exception' => $e::class,
            'file' => $e->getFile(),
            'line' => $e->getLine(),
            'path' => $request?->path ?? '',
        ]);

        foreach ($this->listeners as $listener) {
            $custom = $listener($e, $request);
            if ($custom instanceof Response) {
                return $custom;
            }
        }

        $status = $e instanceof HttpException ? $e->statusCode : 500;
        $message = $e instanceof HttpException
            ? $e->getMessage()
            : ($this->debug ? $e->getMessage() : 'Internal Server Error');

        if ($request !== null && $request->expectsJson()) {
            $payload = [
                'error' => true,
                'status' => $status,
                'message' => $message,
            ];
            if ($this->debug) {
                $payload['exception'] = $e::class;
                $payload['file'] = $e->getFile();
                $payload['line'] = $e->getLine();
            }
            return Response::json($payload, $status);
        }

        $escapedMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $detailsHtml = '';
        if ($this->debug) {
            $escapedFile = htmlspecialchars($e->getFile() . ':' . $e->getLine(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $escapedTrace = htmlspecialchars($e->getTraceAsString(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $detailsHtml = "<p class=\"meta\">{$escapedFile}</p><pre>{$escapedTrace}</pre>";
        }

        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>DENOVA Error {$status}</title>
            <style>
                body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 2rem; }
                .card { max-width: 760px; margin: 4rem auto; background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 2rem; }
                h1 { margin: 0 0 .5rem; font-size: 1.5rem; color: #f87171; }
                p { margin: .5rem 0; line-height: 1.6; }
                .meta { color: #94a3b8; font-family: monospace; font-size: .875rem; }
                pre { background: #020617; color: #cbd5e1; padding: 1rem; border-radius: 8px; overflow-x: auto; font-size: .8rem; line-height: 1.5; }
            </style>
        </head>
        <body>
            <div class="card">
                <h1>Error {$status}</h1>
                <p>{$escapedMessage}</p>
                {$detailsHtml}
            </div>
        </body>
        </html>
        HTML;

        return Response::html($html, $status);
    }
}
