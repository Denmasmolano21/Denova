<?php

declare(strict_types=1);

/**
 * DENOVA — Build the Web, Your Way.
 * Public bootstrap and functional API entry point (v0.4.0 experimental).
 */

require_once __DIR__ . '/core/Env.php';
require_once __DIR__ . '/core/Config.php';
require_once __DIR__ . '/core/Request.php';
require_once __DIR__ . '/core/Response.php';
require_once __DIR__ . '/core/Router.php';
require_once __DIR__ . '/core/ModuleManager.php';
require_once __DIR__ . '/core/Logger.php';
require_once __DIR__ . '/core/HttpException.php';
require_once __DIR__ . '/core/ErrorHandler.php';
require_once __DIR__ . '/core/View.php';
require_once __DIR__ . '/core/Application.php';

use Denova\Core\Application;
use Denova\Core\Env;
use Denova\Core\HttpException;
use Denova\Core\Request;
use Denova\Core\Response;

/**
 * Access or replace the active DENOVA Application instance.
 */
function DenovaApp(?Application $instance = null): Application
{
    static $app = null;

    if ($instance !== null) {
        $app = $instance;
    }

    if ($app === null) {
        $app = new Application();
    }

    return $app;
}

/**
 * Reset the active DENOVA Application instance (useful for tests and fresh bootstrapping).
 *
 * @param array<string, mixed> $config
 */
function DenovaReset(array $config = [], ?string $basePath = null): Application
{
    return DenovaApp(new Application($config, $basePath));
}

/**
 * Get or set configuration values using dot notation.
 * - DenovaConfig('app.name') -> returns value
 * - DenovaConfig('app.debug', false) -> sets value when $isWrite is true
 * - DenovaConfig(['app' => ['name' => 'My Site']]) -> merges array
 */
function DenovaConfig(string|array $key, mixed $value = null): mixed
{
    $app = DenovaApp();

    if (is_array($key)) {
        $app->config->merge($key);
        $app->syncConfig();
        return $app->config->all();
    }

    if (func_num_args() === 1) {
        return $app->config->get($key);
    }

    $app->config->set($key, $value);
    $app->syncConfig();
    return $value;
}

/**
 * Load environment variables from a .env file into the runtime.
 *
 * @return array<string, string>
 */
function LoadEnv(string $path, bool $override = false): array
{
    return Env::load($path, $override);
}

/**
 * Retrieve an environment variable (with casting for true/false/null/empty).
 */
function Env(string $key, mixed $default = null): mixed
{
    return Env::get($key, $default);
}

/**
 * Load a DENOVA module by name (e.g. "database", "ui", "validation", "session") or file path.
 *
 * @return array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}
 */
function UseModule(string $nameOrPath): array
{
    $app = DenovaApp();
    return $app->modules->load($nameOrPath, $app);
}

function HasModule(string $name): bool
{
    return DenovaApp()->modules->has($name);
}

/**
 * @return array<string, array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}>
 */
function GetModules(): array
{
    return DenovaApp()->modules->loaded();
}

// -----------------------------------------------------------------------------
// Lifecycle Callbacks
// -----------------------------------------------------------------------------

function OnWebStart(callable $callback): void
{
    DenovaApp()->on('OnWebStart', $callback);
}

function OnWebReady(callable $callback): void
{
    DenovaApp()->on('OnWebReady', $callback);
}

function OnRequest(callable $callback): void
{
    DenovaApp()->on('OnRequest', $callback);
}

function OnRouteNotFound(callable $callback): void
{
    DenovaApp()->on('OnRouteNotFound', $callback);
}

function OnError(callable $callback): void
{
    DenovaApp()->on('OnError', $callback);
}

function OnWebShutdown(callable $callback): void
{
    DenovaApp()->on('OnWebShutdown', $callback);
}

// -----------------------------------------------------------------------------
// Routing & Middleware
// -----------------------------------------------------------------------------

/**
 * Register a route handler for an HTTP method and path pattern.
 * Accepts closures/callables or [ControllerClass::class, 'method'] bindings.
 *
 * @param callable|array{0: class-string|object, 1: string} $handler
 * @param array<int, callable> $middlewares
 */
function CreateRoute(string $method, string $path, callable|array $handler, array $middlewares = []): void
{
    DenovaApp()->router->add($method, $path, $handler, $middlewares);
}

/**
 * Group routes under a shared URL prefix and optional middleware array.
 * Usage:
 * - CreateGroup('/api', [ApiCorsMiddleware()], function (): void { ... });
 * - CreateGroup('/admin', function (): void { ... });
 *
 * @param array<int, callable>|callable $middlewaresOrCallback
 */
function CreateGroup(string $prefix, array|callable $middlewaresOrCallback, ?callable $callback = null): void
{
    DenovaApp()->router->group($prefix, $middlewaresOrCallback, $callback);
}

/**
 * Register a global middleware callable.
 */
function UseMiddleware(callable $middleware): void
{
    DenovaApp()->addMiddleware($middleware);
}

// -----------------------------------------------------------------------------
// Views, Responses, Redirects & Escaping
// -----------------------------------------------------------------------------

/**
 * Render a page template from the configured pages directory and set it as the response.
 *
 * @param array<string, mixed> $data
 */
function ShowPage(string $page, array $data = [], int $status = 200, ?string $layout = null): Response
{
    $app = DenovaApp();
    $html = $app->view->render($page, $data, $layout);
    return $app->setPendingResponse(Response::html($html, $status));
}

/**
 * Create a safe redirect response and store it as the pending response.
 * External redirects are blocked unless $allowExternal is true.
 */
function Redirect(string $url, int $status = 302, bool $allowExternal = false): Response
{
    $app = DenovaApp();
    $allow = $allowExternal || (bool) $app->config->get('app.allow_external_redirects', false);
    return $app->setPendingResponse(Response::redirect($url, $status, $allow));
}

/**
 * Create a JSON response and store it as the pending response.
 *
 * @param array<string, string> $headers
 */
function JsonResponse(mixed $data, int $status = 200, array $headers = []): Response
{
    $app = DenovaApp();
    return $app->setPendingResponse(Response::json($data, $status, $headers));
}

/**
 * Create a plain text or HTML response and store it as the pending response.
 *
 * @param array<string, string> $headers
 */
function SendResponse(string $body, int $status = 200, array $headers = []): Response
{
    $app = DenovaApp();
    return $app->setPendingResponse(Response::text($body, $status, $headers));
}

/**
 * Abort the current request with an intentional HTTP status code.
 */
function Abort(int $statusCode, string $message = ''): never
{
    throw new HttpException($statusCode, $message);
}

/**
 * Escape text safely for HTML output to prevent XSS.
 */
function Escape(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

// -----------------------------------------------------------------------------
// Alerts / Notifications
// -----------------------------------------------------------------------------

function ShowAlert(string $message, string $type = 'info'): void
{
    DenovaApp()->addAlert($message, $type);
}

/**
 * @return array<int, array{message: string, type: string}>
 */
function GetAlerts(bool $clear = true): array
{
    return DenovaApp()->getAlerts($clear);
}

function HasAlerts(): bool
{
    return DenovaApp()->hasAlerts();
}

// -----------------------------------------------------------------------------
// Security (CSRF) Helpers
// -----------------------------------------------------------------------------

/**
 * Get or generate a CSRF token bound to the current session (or app runtime in CLI).
 */
function CsrfToken(): string
{
    if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
        if (empty($_SESSION['_denova_csrf']) || !is_string($_SESSION['_denova_csrf'])) {
            $_SESSION['_denova_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_denova_csrf'];
    }

    static $fallbackToken = null;
    if ($fallbackToken === null) {
        $fallbackToken = bin2hex(random_bytes(32));
    }
    return $fallbackToken;
}

/**
 * Render a hidden HTML input element containing the active CSRF token.
 */
function CsrfField(string $fieldName = '_csrf'): string
{
    return '<input type="hidden" name="' . Escape($fieldName) . '" value="' . Escape(CsrfToken()) . '">';
}

/**
 * Verify a submitted CSRF token using constant-time comparison.
 */
function VerifyCsrf(?string $token): bool
{
    if (!is_string($token) || $token === '') {
        return false;
    }
    return hash_equals(CsrfToken(), $token);
}

// -----------------------------------------------------------------------------
// Logging & Execution
// -----------------------------------------------------------------------------

/**
 * Write a structured log entry.
 * Named DenovaLog() to avoid colliding with PHP's built-in math function log().
 *
 * @param array<string, mixed> $context
 */
function DenovaLog(string $message, string $level = 'INFO', array $context = []): void
{
    DenovaApp()->logger->log($message, $level, $context);
}

/**
 * Bootstrap error handling, dispatch the incoming HTTP request, and emit the response.
 */
function RunWeb(?Request $request = null): Response
{
    return DenovaApp()->run($request);
}
