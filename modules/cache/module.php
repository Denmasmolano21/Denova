<?php

declare(strict_types=1);

/**
 * DENOVA Cache Module
 * Provides safe JSON-encoded file and in-memory caching with TTL expiration.
 * Uses SHA-256 hashed filenames so keys cannot cause path traversal.
 * Avoids PHP serialize()/unserialize() to prevent object injection vulnerabilities.
 */

if (!function_exists('DenovaCacheConfigStore')) {
    /**
     * @param array<string, mixed>|null $overrides
     * @return array<string, mixed>
     */
    function DenovaCacheConfigStore(?array $overrides = null, bool $reset = false): array
    {
        static $defaults = [
            'driver' => 'file', // 'file' or 'memory'
            'directory' => null,
            'default_ttl' => 300, // seconds
            'prefix' => 'denova_',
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

if (!function_exists('DenovaCacheMemoryStore')) {
    /**
     * Internal in-memory store for driver='memory'.
     *
     * @return array<string, array{value: mixed, expires_at: int|null}>
     */
    function &DenovaCacheMemoryStore(bool $clear = false): array
    {
        static $store = [];
        if ($clear) {
            $store = [];
        }
        return $store;
    }
}

if (!function_exists('CacheConfigure')) {
    /**
     * @param array<string, mixed> $config
     * @return array<string, mixed>
     */
    function CacheConfigure(array $config): array
    {
        $driver = strtolower((string) ($config['driver'] ?? DenovaCacheConfigStore()['driver']));
        if (!in_array($driver, ['file', 'memory'], true)) {
            throw new InvalidArgumentException("Unsupported cache driver '{$driver}'. Supported: file, memory.");
        }
        $config['driver'] = $driver;
        return DenovaCacheConfigStore($config);
    }
}

if (!function_exists('CacheReset')) {
    function CacheReset(): void
    {
        DenovaCacheConfigStore(null, true);
        DenovaCacheMemoryStore(true);
    }
}

if (!function_exists('DenovaCacheKeyPath')) {
    function DenovaCacheKeyPath(string $key): string
    {
        $cfg = DenovaCacheConfigStore();
        $dir = $cfg['directory'] ?? ((string) DenovaConfig('app.base_path') . '/storage/cache');
        $dir = rtrim((string) $dir, DIRECTORY_SEPARATOR);
        $hash = hash('sha256', (string) $cfg['prefix'] . $key);
        return $dir . DIRECTORY_SEPARATOR . $hash . '.cache.json';
    }
}

if (!function_exists('CacheSet')) {
    /**
     * Store a JSON-serializable value in cache.
     *
     * @param int|null $ttl Seconds until expiration; 0 means no expiration; null uses default_ttl.
     */
    function CacheSet(string $key, mixed $value, ?int $ttl = null): bool
    {
        if (trim($key) === '') {
            throw new InvalidArgumentException('Cache key cannot be empty.');
        }

        $cfg = DenovaCacheConfigStore();
        $effectiveTtl = $ttl ?? (int) $cfg['default_ttl'];
        $expiresAt = $effectiveTtl > 0 ? time() + $effectiveTtl : null;
        $payload = [
            'value' => $value,
            'expires_at' => $expiresAt,
        ];

        if ($cfg['driver'] === 'memory') {
            $store = &DenovaCacheMemoryStore();
            $store[(string) $cfg['prefix'] . $key] = $payload;
            return true;
        }

        $file = DenovaCacheKeyPath($key);
        $dir = dirname($file);
        if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException("Failed to create cache directory: {$dir}");
        }

        $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        return file_put_contents($file, $encoded, LOCK_EX) !== false;
    }
}

if (!function_exists('CacheGet')) {
    /**
     * Retrieve a cached value, returning $default when missing or expired.
     */
    function CacheGet(string $key, mixed $default = null): mixed
    {
        $cfg = DenovaCacheConfigStore();

        if ($cfg['driver'] === 'memory') {
            $store = &DenovaCacheMemoryStore();
            $fullKey = (string) $cfg['prefix'] . $key;
            if (!array_key_exists($fullKey, $store)) {
                return $default;
            }
            $entry = $store[$fullKey];
            if ($entry['expires_at'] !== null && time() >= $entry['expires_at']) {
                unset($store[$fullKey]);
                return $default;
            }
            return $entry['value'];
        }

        $file = DenovaCacheKeyPath($key);
        if (!is_file($file)) {
            return $default;
        }

        $raw = file_get_contents($file);
        if ($raw === false) {
            return $default;
        }

        $entry = json_decode($raw, true);
        if (!is_array($entry) || !array_key_exists('value', $entry)) {
            @unlink($file);
            return $default;
        }

        $expiresAt = $entry['expires_at'] ?? null;
        if (is_int($expiresAt) && time() >= $expiresAt) {
            @unlink($file);
            return $default;
        }

        return $entry['value'];
    }
}

if (!function_exists('CacheHas')) {
    function CacheHas(string $key): bool
    {
        $sentinel = new stdClass();
        return CacheGet($key, $sentinel) !== $sentinel;
    }
}

if (!function_exists('CacheDelete')) {
    function CacheDelete(string $key): bool
    {
        $cfg = DenovaCacheConfigStore();
        if ($cfg['driver'] === 'memory') {
            $store = &DenovaCacheMemoryStore();
            $fullKey = (string) $cfg['prefix'] . $key;
            $existed = array_key_exists($fullKey, $store);
            unset($store[$fullKey]);
            return $existed;
        }

        $file = DenovaCacheKeyPath($key);
        return is_file($file) ? unlink($file) : false;
    }
}

if (!function_exists('CacheRemember')) {
    /**
     * Get a value from cache, or compute, store, and return it via $callback on miss.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    function CacheRemember(string $key, ?int $ttl, callable $callback): mixed
    {
        $sentinel = new stdClass();
        $cached = CacheGet($key, $sentinel);
        if ($cached !== $sentinel) {
            return $cached;
        }

        $value = $callback();
        CacheSet($key, $value, $ttl);
        return $value;
    }
}

if (!function_exists('CacheClear')) {
    /**
     * Remove all entries in the active cache driver.
     */
    function CacheClear(): int
    {
        $cfg = DenovaCacheConfigStore();
        if ($cfg['driver'] === 'memory') {
            $store = &DenovaCacheMemoryStore();
            $count = count($store);
            DenovaCacheMemoryStore(true);
            return $count;
        }

        $dir = $cfg['directory'] ?? ((string) DenovaConfig('app.base_path') . '/storage/cache');
        if (!is_dir((string) $dir)) {
            return 0;
        }

        $files = glob(rtrim((string) $dir, DIRECTORY_SEPARATOR) . '/*.cache.json') ?: [];
        $removed = 0;
        foreach ($files as $file) {
            if (is_file($file) && unlink($file)) {
                $removed++;
            }
        }
        return $removed;
    }
}
