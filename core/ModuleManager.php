<?php

declare(strict_types=1);

namespace Denova\Core;

use RuntimeException;

/**
 * Manages registration, loading, and inspection of DENOVA modules.
 */
class ModuleManager
{
    /**
     * @var array<string, array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}>
     */
    private array $modules = [];

    /** @var array<int, string> */
    private array $searchPaths = [];

    /** @var array<string, bool> */
    private array $loading = [];

    /**
     * @param array<int, string> $searchPaths
     */
    public function __construct(array $searchPaths = [])
    {
        $this->searchPaths = $searchPaths;
    }

    public function addSearchPath(string $path): void
    {
        $real = rtrim($path, DIRECTORY_SEPARATOR);
        if (!in_array($real, $this->searchPaths, true)) {
            $this->searchPaths[] = $real;
        }
    }

    /**
     * Load a module by name (from configured search paths) or by explicit file path.
     *
     * @return array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}
     */
    public function load(string $nameOrPath, ?Application $app = null): array
    {
        $isFile = is_file($nameOrPath);
        $name = $isFile ? strtolower(basename(dirname($nameOrPath))) : strtolower(trim($nameOrPath));

        if (isset($this->modules[$name])) {
            return $this->modules[$name];
        }

        if ($name === '' || (!$isFile && preg_match('/^[a-z0-9_-]+$/', $name) !== 1)) {
            throw new RuntimeException("Invalid module name: {$nameOrPath}");
        }

        if (isset($this->loading[$name])) {
            throw new RuntimeException("Circular module dependency detected while loading '{$name}'.");
        }

        $entryFile = $isFile ? $nameOrPath : $this->resolveModuleFile($name);
        if ($entryFile === null || !is_file($entryFile)) {
            throw new RuntimeException(
                "DENOVA module '{$name}' was not found. Checked paths: " . implode(', ', $this->searchPaths)
            );
        }

        $metadata = $this->readMetadata($entryFile, $name);
        $this->assertCompatibleVersion($name, $metadata);

        $this->loading[$name] = true;
        try {
            $requires = $metadata['requires'] ?? [];
            if (is_array($requires)) {
                foreach ($requires as $dependency) {
                    if (!is_string($dependency) || trim($dependency) === '') {
                        continue;
                    }
                    $this->load($dependency, $app);
                }
            }

            // Execute module bootstrap; a module may register functions, callbacks, or return a bootstrap callable.
            $returned = require_once $entryFile;
            if (is_callable($returned) && $app !== null) {
                $returned($app);
            }
        } finally {
            unset($this->loading[$name]);
        }

        $this->modules[$name] = [
            'name' => $name,
            'path' => $entryFile,
            'metadata' => $metadata,
            'loaded' => true,
        ];

        return $this->modules[$name];
    }

    public function has(string $name): bool
    {
        return isset($this->modules[strtolower(trim($name))]);
    }

    /**
     * @return array<string, array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}>
     */
    public function loaded(): array
    {
        return $this->modules;
    }

    /**
     * Inspect metadata and entry path for a discovered or loaded module without executing it.
     *
     * @return array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}|null
     */
    public function info(string $name): ?array
    {
        $key = strtolower(trim($name));
        if ($key === '' || preg_match('/^[a-z0-9_-]+$/', $key) !== 1) {
            return null;
        }
        if (isset($this->modules[$key])) {
            return $this->modules[$key];
        }

        $file = $this->resolveModuleFile($key);
        if ($file === null || !is_file($file)) {
            return null;
        }

        return [
            'name' => $key,
            'path' => $file,
            'metadata' => $this->readMetadata($file, $key),
            'loaded' => false,
        ];
    }

    /**
     * Discover available modules inside configured search paths.
     *
     * @return array<string, array{name: string, path: string, metadata: array<string, mixed>, loaded: bool}>
     */
    public function discover(): array
    {
        $found = [];

        foreach ($this->searchPaths as $basePath) {
            if (!is_dir($basePath)) {
                continue;
            }

            $entries = scandir($basePath);
            if ($entries === false) {
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $dir = $basePath . DIRECTORY_SEPARATOR . $entry;
                if (!is_dir($dir)) {
                    continue;
                }
                try {
                    $file = $this->findEntryInDir($dir);
                } catch (RuntimeException) {
                    continue;
                }
                if ($file === null) {
                    continue;
                }
                $name = strtolower($entry);
                $found[$name] = [
                    'name' => $name,
                    'path' => $file,
                    'metadata' => $this->readMetadata($file, $name),
                    'loaded' => isset($this->modules[$name]),
                ];
            }
        }

        ksort($found);
        return $found;
    }

    private function resolveModuleFile(string $name): ?string
    {
        foreach ($this->searchPaths as $basePath) {
            $dir = $basePath . DIRECTORY_SEPARATOR . $name;
            $file = $this->findEntryInDir($dir);
            if ($file !== null) {
                return $file;
            }

            $singleFile = $basePath . DIRECTORY_SEPARATOR . $name . '.php';
            if (is_file($singleFile)) {
                return $singleFile;
            }
        }

        return null;
    }

    private function findEntryInDir(string $dir): ?string
    {
        $extManifest = $this->readJsonFile($dir . DIRECTORY_SEPARATOR . 'denova-module.json');
        if (is_array($extManifest) && isset($extManifest['entry']) && is_string($extManifest['entry'])) {
            $resolved = $this->resolveSafeEntry($dir, $extManifest['entry']);
            if ($resolved !== null) {
                return $resolved;
            }
        }

        foreach (['module.php', 'index.php'] as $candidate) {
            $path = $dir . DIRECTORY_SEPARATOR . $candidate;
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    private function resolveSafeEntry(string $dir, string $relativeEntry): ?string
    {
        $relativeEntry = trim(str_replace('\\', '/', $relativeEntry));
        if (
            $relativeEntry === ''
            || str_contains($relativeEntry, "\0")
            || str_starts_with($relativeEntry, '/')
            || preg_match('#^[a-zA-Z]:#', $relativeEntry) === 1
            || str_contains($relativeEntry, '..')
        ) {
            throw new RuntimeException("Unsafe module entry path '{$relativeEntry}' in denova-module.json.");
        }

        $baseReal = realpath($dir);
        $targetReal = realpath($dir . DIRECTORY_SEPARATOR . $relativeEntry);
        if ($baseReal === false || $targetReal === false || !is_file($targetReal)) {
            return null;
        }

        $prefix = rtrim($baseReal, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($targetReal, $prefix)) {
            throw new RuntimeException("Module entry path '{$relativeEntry}' escapes module directory.");
        }

        return $targetReal;
    }

    /**
     * @param array<string, mixed> $metadata
     */
    private function assertCompatibleVersion(string $name, array $metadata): void
    {
        $constraint = isset($metadata['denova']) && is_string($metadata['denova'])
            ? trim($metadata['denova'])
            : '';
        if ($constraint === '') {
            return;
        }

        $current = Application::VERSION;
        if (str_starts_with($constraint, '>=')) {
            $min = ltrim(substr($constraint, 2));
            if (version_compare($current, $min, '<')) {
                throw new RuntimeException(
                    "Module '{$name}' requires DENOVA {$constraint}, current version is {$current}."
                );
            }
            return;
        }

        if (str_starts_with($constraint, '>')) {
            $min = ltrim(substr($constraint, 1));
            if (version_compare($current, $min, '<=')) {
                throw new RuntimeException(
                    "Module '{$name}' requires DENOVA {$constraint}, current version is {$current}."
                );
            }
            return;
        }

        if (str_starts_with($constraint, '^')) {
            $min = ltrim(substr($constraint, 1));
            $parts = explode('.', $min);
            $major = (int) ($parts[0] ?? 0);
            $minor = (int) ($parts[1] ?? 0);
            $upper = $major === 0 ? "0." . ($minor + 1) . ".0" : ($major + 1) . ".0.0";
            if (version_compare($current, $min, '<') || version_compare($current, $upper, '>=')) {
                throw new RuntimeException(
                    "Module '{$name}' requires DENOVA {$constraint}, current version is {$current}."
                );
            }
            return;
        }

        if (version_compare($current, $constraint, '<')) {
            throw new RuntimeException(
                "Module '{$name}' requires DENOVA >= {$constraint}, current version is {$current}."
            );
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(string $entryFile, string $fallbackName): array
    {
        $dir = dirname($entryFile);
        foreach (['denova-module.json', 'module.json'] as $manifestName) {
            $manifestPath = $dir . DIRECTORY_SEPARATOR . $manifestName;
            $decoded = $this->readJsonFile($manifestPath);
            if (is_array($decoded)) {
                $decoded['name'] = $decoded['name'] ?? $fallbackName;
                $decoded['version'] = $decoded['version'] ?? '0.1.0';
                $decoded['description'] = $decoded['description'] ?? 'No description provided.';
                $decoded['manifest'] = $manifestName;
                return $decoded;
            }
        }

        // Also check parent dir in case a custom entry sits inside src/
        $parentDir = dirname($dir);
        foreach (['denova-module.json', 'module.json'] as $manifestName) {
            $decoded = $this->readJsonFile($parentDir . DIRECTORY_SEPARATOR . $manifestName);
            if (is_array($decoded) && isset($decoded['entry'])) {
                $decoded['name'] = $decoded['name'] ?? $fallbackName;
                $decoded['version'] = $decoded['version'] ?? '0.1.0';
                $decoded['description'] = $decoded['description'] ?? 'No description provided.';
                $decoded['manifest'] = $manifestName;
                return $decoded;
            }
        }

        return [
            'name' => $fallbackName,
            'version' => '0.1.0',
            'description' => 'No description provided.',
            'manifest' => 'none',
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJsonFile(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $raw = file_get_contents($path);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }
}
