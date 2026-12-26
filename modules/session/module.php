<?php

declare(strict_types=1);

/**
 * DENOVA Session Module
 * Wraps PHP sessions with secure cookie defaults and flash data helpers.
 */

if (!function_exists('SessionStatus')) {
    function SessionStatus(): int
    {
        return session_status();
    }
}

if (!function_exists('SessionStart')) {
    /**
     * Start a secure session if one is not already active.
     *
     * @param array<string, mixed> $options
     */
    function SessionStart(array $options = []): bool
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return true;
        }

        if (headers_sent($file, $line)) {
            throw new RuntimeException("Cannot start session: headers already sent in {$file}:{$line}.");
        }

        $isHttps = !empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off';
        $defaults = [
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => $isHttps,
            'cookie_path' => '/',
        ];

        $started = session_start(array_merge($defaults, $options));
        if (!$started) {
            throw new RuntimeException('Failed to start PHP session.');
        }

        return true;
    }
}

if (!function_exists('SessionEnsure')) {
    function SessionEnsure(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            if (PHP_SAPI === 'cli' && headers_sent()) {
                return;
            }
            SessionStart();
        }
    }
}

if (!function_exists('SessionSet')) {
    function SessionSet(string $key, mixed $value): void
    {
        SessionEnsure();
        $_SESSION[$key] = $value;
    }
}

if (!function_exists('SessionGet')) {
    function SessionGet(string $key, mixed $default = null): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $default;
        }
        return $_SESSION[$key] ?? $default;
    }
}

if (!function_exists('SessionHas')) {
    function SessionHas(string $key): bool
    {
        return session_status() === PHP_SESSION_ACTIVE && array_key_exists($key, $_SESSION);
    }
}

if (!function_exists('SessionDelete')) {
    function SessionDelete(string $key): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[$key]);
        }
    }
}

if (!function_exists('SessionFlash')) {
    function SessionFlash(string $key, mixed $value): void
    {
        SessionEnsure();
        if (!isset($_SESSION['_denova_flash']) || !is_array($_SESSION['_denova_flash'])) {
            $_SESSION['_denova_flash'] = [];
        }
        $_SESSION['_denova_flash'][$key] = $value;
    }
}

if (!function_exists('SessionGetFlash')) {
    function SessionGetFlash(string $key, mixed $default = null): mixed
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return $default;
        }
        if (!isset($_SESSION['_denova_flash']) || !is_array($_SESSION['_denova_flash'])) {
            return $default;
        }
        if (!array_key_exists($key, $_SESSION['_denova_flash'])) {
            return $default;
        }
        $value = $_SESSION['_denova_flash'][$key];
        unset($_SESSION['_denova_flash'][$key]);
        return $value;
    }
}

if (!function_exists('SessionRegenerate')) {
    function SessionRegenerate(bool $deleteOldSession = true): bool
    {
        SessionEnsure();
        return session_regenerate_id($deleteOldSession);
    }
}

if (!function_exists('SessionDestroy')) {
    function SessionDestroy(): bool
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return true;
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name() ?: 'PHPSESSID',
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => $params['secure'],
                    'httponly' => $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        return session_destroy();
    }
}
