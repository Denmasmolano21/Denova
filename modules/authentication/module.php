<?php

declare(strict_types=1);

/**
 * DENOVA Authentication Module
 * Secure session-based authentication using password_hash()/password_verify() and PDO prepared statements.
 * Works alongside the `database` and `session` modules.
 */

use Denova\Core\Request;
use Denova\Core\Response;

if (!function_exists('DenovaAuthConfigStore')) {
    /**
     * Internal configuration and CLI fallback auth state store.
     *
     * @param array<string, mixed>|null $overrides
     * @return array<string, mixed>
     */
    function DenovaAuthConfigStore(?array $overrides = null, bool $reset = false): array
    {
        static $defaults = [
            'table' => 'users',
            'id_column' => 'id',
            'email_column' => 'email',
            'name_column' => 'name',
            'password_column' => 'password_hash',
            'created_at_column' => 'created_at',
            'session_key' => '_denova_auth_user_id',
            'connection' => 'default',
            'password_algo' => PASSWORD_DEFAULT,
            'min_password_length' => 8,
        ];

        static $config = null;

        if ($config === null || $reset) {
            $config = $defaults;
        }

        if ($overrides !== null) {
            $config = array_replace($config, $overrides);
        }

        return $config;
    }
}

if (!function_exists('DenovaAuthMemoryState')) {
    /**
     * Fallback auth ID storage used only when PHP sessions cannot be started (e.g. CLI unit tests).
     */
    function DenovaAuthMemoryState(bool $write = false, int|string|null $userId = null): int|string|null
    {
        static $state = null;
        if ($write) {
            $state = $userId;
        }
        return $state;
    }
}

if (!function_exists('AuthConfigure')) {
    /**
     * Configure authentication table, columns, password algorithm, and connection name.
     *
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    function AuthConfigure(array $config): array
    {
        return DenovaAuthConfigStore($config);
    }
}

if (!function_exists('AuthReset')) {
    /**
     * Reset authentication configuration and in-memory state (useful in tests).
     */
    function AuthReset(): void
    {
        DenovaAuthConfigStore(null, true);
        DenovaAuthMemoryState(true, null);
    }
}

if (!function_exists('AuthHashPassword')) {
    /**
     * Hash a plaintext password using PHP's password_hash() API.
     */
    function AuthHashPassword(string $password): string
    {
        if ($password === '') {
            throw new InvalidArgumentException('Password cannot be empty.');
        }

        $cfg = DenovaAuthConfigStore();
        $algo = $cfg['password_algo'] ?? PASSWORD_DEFAULT;
        $hash = password_hash($password, $algo);

        if (!is_string($hash) || $hash === '') {
            throw new RuntimeException('Failed to hash password.');
        }

        return $hash;
    }
}

if (!function_exists('AuthVerifyPassword')) {
    /**
     * Verify a plaintext password against a stored password hash.
     */
    function AuthVerifyPassword(string $password, string $hash): bool
    {
        if ($password === '' || $hash === '') {
            return false;
        }
        return password_verify($password, $hash);
    }
}

if (!function_exists('AuthEnsureTable')) {
    /**
     * Create the default users table if it does not already exist (SQLite and MySQL).
     */
    function AuthEnsureTable(?string $connection = null): void
    {
        if (!function_exists('DatabaseConnection')) {
            throw new RuntimeException("Authentication module requires the 'database' module. Call UseModule('database').");
        }

        $cfg = DenovaAuthConfigStore();
        $conn = $connection ?? (string) $cfg['connection'];
        $pdo = DatabaseConnection($conn);
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        $table = DatabaseAssertIdentifier((string) $cfg['table']);
        $idCol = DatabaseAssertIdentifier((string) $cfg['id_column']);
        $emailCol = DatabaseAssertIdentifier((string) $cfg['email_column']);
        $nameCol = DatabaseAssertIdentifier((string) $cfg['name_column']);
        $passCol = DatabaseAssertIdentifier((string) $cfg['password_column']);
        $createdCol = DatabaseAssertIdentifier((string) $cfg['created_at_column']);

        if ($driver === 'mysql') {
            $sql = "CREATE TABLE IF NOT EXISTS {$table} (
                {$idCol} INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                {$emailCol} VARCHAR(191) NOT NULL UNIQUE,
                {$nameCol} VARCHAR(191) NOT NULL DEFAULT '',
                {$passCol} VARCHAR(255) NOT NULL,
                {$createdCol} DATETIME NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        } else {
            $sql = "CREATE TABLE IF NOT EXISTS {$table} (
                {$idCol} INTEGER PRIMARY KEY AUTOINCREMENT,
                {$emailCol} TEXT NOT NULL UNIQUE,
                {$nameCol} TEXT NOT NULL DEFAULT '',
                {$passCol} TEXT NOT NULL,
                {$createdCol} TEXT NOT NULL
            )";
        }

        $pdo->exec($sql);
    }
}

if (!function_exists('AuthRegister')) {
    /**
     * Register a new user with hashed password.
     *
     * @param array<string, mixed> $extra
     * @return array{ok: bool, error: ?string, user: ?array<string, mixed>}
     */
    function AuthRegister(string $email, string $password, string $name = '', array $extra = []): array
    {
        if (!function_exists('DatabaseGet')) {
            throw new RuntimeException("Authentication module requires the 'database' module. Call UseModule('database').");
        }

        $cfg = DenovaAuthConfigStore();
        $conn = (string) $cfg['connection'];
        $table = DatabaseAssertIdentifier((string) $cfg['table']);
        $emailCol = DatabaseAssertIdentifier((string) $cfg['email_column']);
        $nameCol = DatabaseAssertIdentifier((string) $cfg['name_column']);
        $passCol = DatabaseAssertIdentifier((string) $cfg['password_column']);
        $createdCol = DatabaseAssertIdentifier((string) $cfg['created_at_column']);

        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || filter_var($normalizedEmail, FILTER_VALIDATE_EMAIL) === false) {
            return ['ok' => false, 'error' => 'Alamat email tidak valid.', 'user' => null];
        }

        $minLength = max(6, (int) $cfg['min_password_length']);
        $passLength = function_exists('mb_strlen') ? mb_strlen($password) : strlen($password);
        if ($passLength < $minLength) {
            return [
                'ok' => false,
                'error' => "Password minimal {$minLength} karakter.",
                'user' => null,
            ];
        }

        $existing = DatabaseGet(
            "SELECT * FROM {$table} WHERE {$emailCol} = :email LIMIT 1",
            [':email' => $normalizedEmail],
            $conn
        );
        if ($existing !== null) {
            return ['ok' => false, 'error' => 'Email sudah terdaftar.', 'user' => null];
        }

        $data = array_merge($extra, [
            $emailCol => $normalizedEmail,
            $nameCol => trim($name),
            $passCol => AuthHashPassword($password),
            $createdCol => gmdate('Y-m-d H:i:s'),
        ]);

        // Prevent callers from injecting an unhashed password column override via $extra
        $data[$passCol] = AuthHashPassword($password);
        $data[$emailCol] = $normalizedEmail;

        $insertId = DatabaseInsert($table, $data, $conn);
        $idCol = DatabaseAssertIdentifier((string) $cfg['id_column']);
        $user = DatabaseGet(
            "SELECT * FROM {$table} WHERE {$idCol} = :id LIMIT 1",
            [':id' => $insertId],
            $conn
        );

        if ($user !== null) {
            unset($user[$passCol]);
        }

        return ['ok' => true, 'error' => null, 'user' => $user];
    }
}

if (!function_exists('AuthLoginById')) {
    /**
     * Mark a user ID as logged in (regenerating session ID when a session is active).
     */
    function AuthLoginById(int|string $userId): void
    {
        $cfg = DenovaAuthConfigStore();
        $sessionKey = (string) $cfg['session_key'];

        if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
            if (!headers_sent()) {
                SessionRegenerate(true);
            }
            $_SESSION[$sessionKey] = $userId;
            return;
        }

        if (PHP_SAPI !== 'cli' && function_exists('SessionStart')) {
            SessionStart();
            SessionRegenerate(true);
            $_SESSION[$sessionKey] = $userId;
            return;
        }

        DenovaAuthMemoryState(true, $userId);
    }
}

if (!function_exists('AuthAttempt')) {
    /**
     * Attempt to authenticate a user with email and plaintext password.
     * Transparently rehashes password when algorithm/cost changes.
     */
    function AuthAttempt(string $email, string $password): bool
    {
        if (!function_exists('DatabaseGet')) {
            throw new RuntimeException("Authentication module requires the 'database' module. Call UseModule('database').");
        }

        $normalizedEmail = strtolower(trim($email));
        if ($normalizedEmail === '' || $password === '') {
            return false;
        }

        $cfg = DenovaAuthConfigStore();
        $conn = (string) $cfg['connection'];
        $table = DatabaseAssertIdentifier((string) $cfg['table']);
        $idCol = DatabaseAssertIdentifier((string) $cfg['id_column']);
        $emailCol = DatabaseAssertIdentifier((string) $cfg['email_column']);
        $passCol = DatabaseAssertIdentifier((string) $cfg['password_column']);

        $user = DatabaseGet(
            "SELECT * FROM {$table} WHERE {$emailCol} = :email LIMIT 1",
            [':email' => $normalizedEmail],
            $conn
        );

        if ($user === null) {
            return false;
        }

        $hash = (string) ($user[$passCol] ?? '');
        if (!AuthVerifyPassword($password, $hash)) {
            return false;
        }

        $algo = $cfg['password_algo'] ?? PASSWORD_DEFAULT;
        if (password_needs_rehash($hash, $algo)) {
            DatabaseUpdate(
                $table,
                [$passCol => AuthHashPassword($password)],
                [$idCol => $user[$idCol]],
                $conn
            );
        }

        AuthLoginById($user[$idCol]);
        return true;
    }
}

if (!function_exists('AuthId')) {
    /**
     * Return the currently authenticated user ID, or null when logged out.
     */
    function AuthId(): int|string|null
    {
        $cfg = DenovaAuthConfigStore();
        $sessionKey = (string) $cfg['session_key'];

        if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
            $id = $_SESSION[$sessionKey] ?? null;
            return (is_int($id) || is_string($id)) ? $id : null;
        }

        return DenovaAuthMemoryState(false);
    }
}

if (!function_exists('AuthCheck')) {
    function AuthCheck(): bool
    {
        return AuthId() !== null;
    }
}

if (!function_exists('AuthUser')) {
    /**
     * Fetch the currently authenticated user row without the password hash column.
     *
     * @return array<string, mixed>|null
     */
    function AuthUser(): ?array
    {
        $id = AuthId();
        if ($id === null) {
            return null;
        }

        if (!function_exists('DatabaseGet')) {
            throw new RuntimeException("Authentication module requires the 'database' module. Call UseModule('database').");
        }

        $cfg = DenovaAuthConfigStore();
        $conn = (string) $cfg['connection'];
        $table = DatabaseAssertIdentifier((string) $cfg['table']);
        $idCol = DatabaseAssertIdentifier((string) $cfg['id_column']);
        $passCol = DatabaseAssertIdentifier((string) $cfg['password_column']);

        $user = DatabaseGet(
            "SELECT * FROM {$table} WHERE {$idCol} = :id LIMIT 1",
            [':id' => $id],
            $conn
        );

        if ($user === null) {
            return null;
        }

        unset($user[$passCol]);
        return $user;
    }
}

if (!function_exists('AuthLogout')) {
    /**
     * Log out the current user and rotate the session ID when a session is active.
     */
    function AuthLogout(): void
    {
        $cfg = DenovaAuthConfigStore();
        $sessionKey = (string) $cfg['session_key'];

        if (function_exists('SessionStatus') && SessionStatus() === PHP_SESSION_ACTIVE) {
            unset($_SESSION[$sessionKey]);
            if (!headers_sent()) {
                SessionRegenerate(true);
            }
        }

        DenovaAuthMemoryState(true, null);
    }
}

if (!function_exists('AuthRequireMiddleware')) {
    /**
     * Create a route/global middleware that blocks unauthenticated requests.
     * Returns 401 JSON for API requests, or redirects with a flash alert for HTML requests.
     */
    function AuthRequireMiddleware(string $redirectTo = '/login'): callable
    {
        return static function (Request $request, callable $next) use ($redirectTo): Response {
            if (AuthCheck()) {
                return $next($request);
            }

            if ($request->expectsJson()) {
                return Response::json([
                    'error' => true,
                    'status' => 401,
                    'message' => 'Authentication required.',
                ], 401);
            }

            ShowAlert('Silakan masuk terlebih dahulu untuk mengakses halaman ini.', 'warning');
            return Response::redirect($redirectTo);
        };
    }
}
