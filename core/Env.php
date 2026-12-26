<?php

declare(strict_types=1);

namespace Denova\Core;

use RuntimeException;

/**
 * Lightweight zero-dependency .env file loader and typed environment accessor.
 */
class Env
{
    /** @var array<string, string> */
    private static array $loaded = [];

    /**
     * Load key=value pairs from a .env file into the internal store, $_ENV, and getenv().
     * Existing environment variables are preserved unless $override is true.
     *
     * @return array<string, string>
     */
    public static function load(string $path, bool $override = false): array
    {
        if (!is_file($path)) {
            return [];
        }

        if (!is_readable($path)) {
            throw new RuntimeException("Environment file is not readable: {$path}");
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES);
        if ($lines === false) {
            throw new RuntimeException("Failed to read environment file: {$path}");
        }

        $parsed = [];
        foreach ($lines as $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $eqPos = strpos($line, '=');
            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            if ($key === '' || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $key) !== 1) {
                continue;
            }

            $rawValue = trim(substr($line, $eqPos + 1));
            $value = self::parseValue($rawValue);

            $parsed[$key] = $value;

            $exists = array_key_exists($key, self::$loaded)
                || array_key_exists($key, $_ENV)
                || getenv($key) !== false;

            if ($override || !$exists) {
                self::$loaded[$key] = $value;
                $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        return $parsed;
    }

    /**
     * Retrieve an environment variable with lightweight literal casting
     * ("true", "false", "null", "empty").
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $raw = null;

        if (array_key_exists($key, self::$loaded)) {
            $raw = self::$loaded[$key];
        } elseif (array_key_exists($key, $_ENV)) {
            $raw = $_ENV[$key];
        } else {
            $envVal = getenv($key);
            if ($envVal !== false) {
                $raw = $envVal;
            }
        }

        if ($raw === null) {
            return $default;
        }

        if (!is_string($raw)) {
            return $raw;
        }

        return match (strtolower($raw)) {
            'true', '(true)' => true,
            'false', '(false)' => false,
            'null', '(null)' => null,
            'empty', '(empty)' => '',
            default => $raw,
        };
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, self::$loaded)
            || array_key_exists($key, $_ENV)
            || getenv($key) !== false;
    }

    public static function set(string $key, mixed $value): void
    {
        $stringValue = match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            $value === null => 'null',
            default => (string) $value,
        };

        self::$loaded[$key] = $stringValue;
        $_ENV[$key] = $stringValue;
        putenv("{$key}={$stringValue}");
    }

    /**
     * Remove keys loaded via Env::load() / Env::set() (useful for isolated tests).
     */
    public static function clear(): void
    {
        foreach (array_keys(self::$loaded) as $key) {
            unset($_ENV[$key]);
            putenv($key);
        }
        self::$loaded = [];
    }

    private static function parseValue(string $rawValue): string
    {
        if ($rawValue === '') {
            return '';
        }

        $first = $rawValue[0];
        if ($first === '"' || $first === "'") {
            $len = strlen($rawValue);
            $result = '';
            $escaped = false;

            for ($i = 1; $i < $len; $i++) {
                $ch = $rawValue[$i];
                if ($first === '"' && $escaped) {
                    $result .= match ($ch) {
                        'n' => "\n",
                        'r' => "\r",
                        't' => "\t",
                        '"' => '"',
                        '\\' => '\\',
                        default => '\\' . $ch,
                    };
                    $escaped = false;
                    continue;
                }
                if ($first === '"' && $ch === '\\') {
                    $escaped = true;
                    continue;
                }
                if ($ch === $first) {
                    return $result;
                }
                $result .= $ch;
            }

            return trim($rawValue, $first);
        }

        // Strip inline comments on unquoted values when preceded by whitespace.
        $commentPos = preg_match('/\s+#/', $rawValue, $m, PREG_OFFSET_CAPTURE) === 1
            ? (int) $m[0][1]
            : false;

        if ($commentPos !== false) {
            $rawValue = substr($rawValue, 0, $commentPos);
        }

        return trim($rawValue);
    }
}
