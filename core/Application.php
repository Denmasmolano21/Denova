<?php

declare(strict_types=1);

namespace Denova\Core;

use InvalidArgumentException;
use Throwable;

/**
 * Central DENOVA application container managing lifecycle, routing, modules, and responses.
 */
class Application
{
    public const VERSION = '0.4.0';

    private const ALLOWED_EVENTS = [
        'OnWebStart',
        'OnWebReady',
        'OnRequest',
        'OnRouteNotFound',
        'OnError',
        'OnWebShutdown',
    ];

    public readonly Config $config;
    public readonly Router $router;
    public readonly ModuleManager $modules;
    public readonly Logger $logger;
    public readonly ErrorHandler $errorHandler;
    public readonly View $view;

    /** @var array<string, array<int, callable>> */
    private array $callbacks = [];

    /** @var array<int, callable> */
    private array $middlewares = [];

    /** @var array<int, array{message: string, type: string}> */
    private array $alerts = [];

    private ?Response $pendingResponse = null;
    private ?Request $currentRequest = null;
    private bool $started = false;
    private bool $ready = false;

    /**
     * @param array<string, mixed> $config
     */
    public function __construct(array $config = [], ?string $basePath = null)
    {
        $frameworkRoot = dirname(__DIR__);
        $appRoot = $basePath ?? (getcwd() ?: $frameworkRoot);

        $envFile = $appRoot . DIRECTORY_SEPARATOR . '.env';
        if (is_file($envFile)) {
            Env::load($envFile);
        }

        $defaults = [
            'app' => [
                'name' => (string) Env::get('APP_NAME', 'DENOVA App'),
                'env' => (string) Env::get('APP_ENV', 'development'),
                'debug' => (bool) Env::get('APP_DEBUG', true),
                'base_path' => $appRoot,
                'pages_path' => $appRoot . DIRECTORY_SEPARATOR . 'pages',
                'layout' => null,
                'log_file' => null,
                'allow_external_redirects' => (bool) Env::get('APP_ALLOW_EXTERNAL_REDIRECTS', false),
            ],
            'modules' => [
                'paths' => [
                    $appRoot . DIRECTORY_SEPARATOR . 'modules',
                    $frameworkRoot . DIRECTORY_SEPARATOR . 'modules',
                ],
            ],
        ];

        $this->config = new Config($defaults);
        if ($config !== []) {
            $this->config->merge($config);
        }

        $this->router = new Router();
        $this->modules = new ModuleManager((array) $this->config->get('modules.paths', []));
        $this->logger = new Logger($this->config->get('app.log_file'));
        $this->errorHandler = new ErrorHandler($this->logger, (bool) $this->config->get('app.debug', true));
        $this->view = new View(
            (string) $this->config->get('app.pages_path'),
            $this->config->get('app.layout')
        );

        foreach (self::ALLOWED_EVENTS as $event) {
            $this->callbacks[$event] = [];
        }
    }

    /**
     * Register a lifecycle callback.
     */
    public function on(string $event, callable $callback): void
    {
        if (!array_key_exists($event, $this->callbacks)) {
            throw new InvalidArgumentException(
                "Unknown DENOVA event '{$event}'. Allowed: " . implode(', ', self::ALLOWED_EVENTS)
            );
        }

        $this->callbacks[$event][] = $callback;

        if ($event === 'OnError') {
            $this->errorHandler->addListener($callback);
        }
    }

    /**
     * Add a global middleware callable with signature:
     * function (Request $request, callable $next): Response
     */
    public function addMiddleware(callable $middleware): void
    {
        $this->middlewares[] = $middleware;
    }

    /**
     * Apply runtime configuration changes to dependent core components.
     */
    public function syncConfig(): void
    {
        $this->errorHandler->setDebug((bool) $this->config->get('app.debug', true));
        $this->logger->setLogFile($this->config->get('app.log_file'));
        $this->view->setPagesPath((string) $this->config->get('app.pages_path'));
        $this->view->setDefaultLayout($this->config->get('app.layout'));

        $paths = (array) $this->config->get('modules.paths', []);
        foreach ($paths as $path) {
            if (is_string($path) && $path !== '') {
                $this->modules->addSearchPath($path);
            }
        }
    }

    /**
     * Trigger OnWebStart once.
     */
    public function boot(): void
    {
        if ($this->started) {
            return;
        }
        $this->syncConfig();
        $this->started = true;
        $this->emit('OnWebStart');
    }

    /**
     * Trigger OnWebReady once.
     */
    public function markReady(): void
    {
        if ($this->ready) {
            return;
        }
        $this->ready = true;
        $this->emit('OnWebReady');
    }

    /**
     * Set a pending response produced by API helpers like ShowPage() or Redirect().
     */
    public function setPendingResponse(Response $response): Response
    {
        $this->pendingResponse = $response;
        return $response;
    }

    public function getCurrentRequest(): ?Request
    {
        return $this->currentRequest;
    }

    /**
     * Queue an alert message. Uses the session module if loaded and active.
     */
    public function addAlert(string $message, string $type = 'info'): void
    {
        $allowed = ['info', 'success', 'warning', 'error'];
        $normalizedType = strtolower(trim($type));
        if (!in_array($normalizedType, $allowed, true)) {
            throw new InvalidArgumentException(
                "Invalid alert type '{$type}'. Allowed: " . implode(', ', $allowed)
            );
        }

        $alert = ['message' => $message, 'type' => $normalizedType];

        if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
            if (!isset($_SESSION['_denova_alerts']) || !is_array($_SESSION['_denova_alerts'])) {
                $_SESSION['_denova_alerts'] = [];
            }
            $_SESSION['_denova_alerts'][] = $alert;
            return;
        }

        $this->alerts[] = $alert;
    }

    /**
     * Retrieve queued alerts and clear them when $clear is true.
     *
     * @return array<int, array{message: string, type: string}>
     */
    public function getAlerts(bool $clear = true): array
    {
        $items = $this->alerts;

        if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
            $sessionAlerts = $_SESSION['_denova_alerts'] ?? [];
            if (is_array($sessionAlerts)) {
                $items = array_merge($sessionAlerts, $items);
            }
            if ($clear) {
                unset($_SESSION['_denova_alerts']);
            }
        }

        if ($clear) {
            $this->alerts = [];
        }

        return $items;
    }

    public function hasAlerts(): bool
    {
        return $this->getAlerts(false) !== [];
    }

    /**
     * Dispatch a Request through the full lifecycle and return the resulting Response.
     */
    public function handle(Request $request): Response
    {
        $this->pendingResponse = null;
        $this->currentRequest = $request;

        try {
            $this->boot();
            $this->markReady();

            foreach ($this->callbacks['OnRequest'] as $callback) {
                $result = $callback($request);
                if ($result instanceof Response) {
                    return $this->finalize($result, $request);
                }
                if ($this->pendingResponse !== null) {
                    return $this->finalize($this->pendingResponse, $request);
                }
            }

            $match = $this->router->match($request->method, $request->path);

            if ($match['status'] === 'not_found') {
                return $this->finalize($this->handleNotFound($request), $request);
            }

            if ($match['status'] === 'method_not_allowed') {
                /** @var array<int, string> $allowed */
                $allowed = $match['allowed'];
                $response = $request->expectsJson()
                    ? Response::json(['error' => true, 'status' => 405, 'message' => 'Method Not Allowed'], 405)
                    : Response::text('405 Method Not Allowed', 405);
                $response->header('Allow', implode(', ', $allowed));
                return $this->finalize($response, $request);
            }

            /** @var array<string, string> $params */
            $params = $match['params'];
            $matchedRequest = $request->withParams($params);
            $this->currentRequest = $matchedRequest;

            $handler = $match['handler'];
            $pipeline = array_merge($this->middlewares, $match['middlewares']);

            $coreAction = function (Request $req) use ($handler): Response {
                $this->pendingResponse = null;
                $result = $handler($req);

                if ($result instanceof Response) {
                    return $result;
                }
                if ($this->pendingResponse !== null) {
                    return $this->pendingResponse;
                }
                if (is_string($result)) {
                    return Response::html($result);
                }
                if (is_array($result)) {
                    return Response::json($result);
                }
                return Response::html('');
            };

            $response = $this->runPipeline($pipeline, $matchedRequest, $coreAction);
            return $this->finalize($response, $matchedRequest);
        } catch (Throwable $e) {
            $response = $this->errorHandler->handleException($e, $request);
            return $this->finalize($response, $request);
        } finally {
            $this->currentRequest = null;
            $this->pendingResponse = null;
        }
    }

    /**
     * Handle the current global HTTP request and emit the response.
     */
    public function run(?Request $request = null): Response
    {
        $this->errorHandler->register();
        $response = $this->handle($request ?? Request::fromGlobals());
        $response->send();
        return $response;
    }

    /**
     * @param array<int, callable> $middlewares
     * @param callable(Request): Response $destination
     */
    private function runPipeline(array $middlewares, Request $request, callable $destination): Response
    {
        $runner = array_reduce(
            array_reverse($middlewares),
            function (callable $next, callable $middleware): callable {
                return function (Request $req) use ($middleware, $next): Response {
                    $result = $middleware($req, $next);
                    if ($result instanceof Response) {
                        return $result;
                    }
                    if ($this->pendingResponse !== null) {
                        return $this->pendingResponse;
                    }
                    return $next($req);
                };
            },
            $destination
        );

        return $runner($request);
    }

    private function handleNotFound(Request $request): Response
    {
        foreach ($this->callbacks['OnRouteNotFound'] as $callback) {
            $this->pendingResponse = null;
            $result = $callback($request);
            if ($result instanceof Response) {
                $result->status($result->status() === 200 ? 404 : $result->status());
                return $result;
            }
            if ($this->pendingResponse !== null) {
                if ($this->pendingResponse->status() === 200) {
                    $this->pendingResponse->status(404);
                }
                return $this->pendingResponse;
            }
        }

        if ($request->expectsJson()) {
            return Response::json([
                'error' => true,
                'status' => 404,
                'message' => "Route not found: {$request->path}",
            ], 404);
        }

        $safePath = htmlspecialchars($request->path, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = <<<HTML
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>404 Not Found — DENOVA</title>
            <style>
                body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 2rem; }
                .card { max-width: 560px; margin: 5rem auto; background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 2rem; text-align: center; }
                h1 { margin: 0 0 .5rem; font-size: 2rem; color: #38bdf8; }
                p { color: #cbd5e1; }
                code { background: #0f172a; padding: .2rem .5rem; border-radius: 6px; color: #f8fafc; }
            </style>
        </head>
        <body>
            <div class="card">
                <h1>404</h1>
                <p>Halaman tidak ditemukan untuk route <code>{$safePath}</code>.</p>
            </div>
        </body>
        </html>
        HTML;

        return Response::html($html, 404);
    }

    private function finalize(Response $response, Request $request): Response
    {
        $this->emit('OnWebShutdown', $request, $response);
        return $response;
    }

    private function emit(string $event, mixed ...$args): void
    {
        foreach ($this->callbacks[$event] ?? [] as $callback) {
            $callback(...$args);
        }
    }
}
