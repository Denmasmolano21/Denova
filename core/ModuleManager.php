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

        $entryFile = $isFile ? $nameOrPath : $this->resolveModuleFile($name);
        if ($entryFile === null || !is_file($entryFile)) {
            throw new RuntimeException(
                "DENOVA module '{$name}' was not found. Checked paths: " . implode(', ', $this->searchPaths)
            );
        }

        $metadata = $this->readMetadata($entryFile, $name);

        // Execute module bootstrap; a module may register functions, callbacks, or return a bootstrap callable.
        $returned = require_once $entryFile;
        if (is_callable($returned) && $app !== null) {
            $returned($app);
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
                $file = $this->findEntryInDir($dir);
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
        foreach (['module.php', 'index.php'] as $candidate) {
            $path = $dir . DIRECTORY_SEPARATOR . $candidate;
            if (is_file($path)) {
                return $path;
            }
        }
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function readMetadata(string $entryFile, string $fallbackName): array
    {
        $manifest = dirname($entryFile) . DIRECTORY_SEPARATOR . 'module.json';
        if (is_file($manifest)) {
            $raw = file_get_contents($manifest);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
        }

        return [
            'name' => $fallbackName,
            'version' => '0.1.0',
            'description' => 'No description provided.',
        ];
    }
}
