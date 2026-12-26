<?php

declare(strict_types=1);

namespace Denova\Core;

use RuntimeException;

/**
 * PHP template renderer with optional layout wrapping and safe output escaping.
 */
class View
{
    private string $pagesPath;
    private ?string $defaultLayout;

    public function __construct(string $pagesPath, ?string $defaultLayout = null)
    {
        $this->pagesPath = rtrim($pagesPath, DIRECTORY_SEPARATOR);
        $this->defaultLayout = $defaultLayout;
    }

    public function setPagesPath(string $pagesPath): void
    {
        $this->pagesPath = rtrim($pagesPath, DIRECTORY_SEPARATOR);
    }

    public function getPagesPath(): string
    {
        return $this->pagesPath;
    }

    public function setDefaultLayout(?string $layout): void
    {
        $this->defaultLayout = $layout;
    }

    /**
     * Render a page template and optionally wrap it inside a layout template.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $page, array $data = [], ?string $layout = null): string
    {
        $pageFile = $this->resolveFile($page);
        $content = $this->renderFile($pageFile, $data);

        $chosenLayout = $layout ?? $this->defaultLayout;
        if ($chosenLayout !== null && $chosenLayout !== '') {
            $layoutFile = $this->resolveFile($chosenLayout);
            $layoutData = array_merge($data, ['content' => $content]);
            return $this->renderFile($layoutFile, $layoutData);
        }

        return $content;
    }

    /**
     * Resolve a template name safely within the configured pages directory.
     */
    private function resolveFile(string $name): string
    {
        $name = trim($name);
        if ($name === '' || str_contains($name, '..') || str_contains($name, "\0")) {
            throw new RuntimeException("Invalid page name: {$name}");
        }

        $relative = str_ends_with($name, '.php') ? $name : $name . '.php';
        $relative = ltrim(str_replace(['\\', '//'], '/', $relative), '/');
        $fullPath = $this->pagesPath . DIRECTORY_SEPARATOR . $relative;

        if (!is_file($fullPath)) {
            throw new RuntimeException(
                "DENOVA page '{$name}' not found at '{$fullPath}'."
            );
        }

        return $fullPath;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderFile(string $file, array $data): string
    {
        $render = static function (string $__denovaFile, array $__denovaData): string {
            extract($__denovaData, EXTR_SKIP);
            ob_start();
            try {
                require $__denovaFile;
                $output = ob_get_clean();
                return $output === false ? '' : $output;
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        return $render($file, $data);
    }
}
