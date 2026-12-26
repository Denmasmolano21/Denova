<?php

declare(strict_types=1);

/**
 * DENOVA UI Module
 * Renders flash alerts and reusable component templates with XSS-safe escaping.
 */

if (!function_exists('RenderAlerts')) {
    /**
     * Render all queued alerts as accessible HTML elements.
     */
    function RenderAlerts(bool $clear = true): string
    {
        $alerts = GetAlerts($clear);
        if ($alerts === []) {
            return '';
        }

        $html = '<div class="denova-alerts" role="status" aria-live="polite">' . PHP_EOL;
        foreach ($alerts as $alert) {
            $type = in_array($alert['type'], ['info', 'success', 'warning', 'error'], true)
                ? $alert['type']
                : 'info';
            $message = Escape($alert['message']);
            $html .= sprintf(
                '  <div class="denova-alert denova-alert-%s">%s</div>' . PHP_EOL,
                $type,
                $message
            );
        }
        $html .= '</div>';

        return $html;
    }
}

if (!function_exists('RenderComponent')) {
    /**
     * Render a reusable component template located in <base_path>/components/.
     *
     * @param array<string, mixed> $props
     */
    function RenderComponent(string $name, array $props = []): string
    {
        $name = trim($name);
        if ($name === '' || str_contains($name, '..') || str_contains($name, "\0")) {
            throw new InvalidArgumentException("Invalid component name: {$name}");
        }

        $basePath = (string) DenovaConfig('app.base_path');
        $relative = str_ends_with($name, '.php') ? $name : $name . '.php';
        $file = rtrim($basePath, DIRECTORY_SEPARATOR) . '/components/' . ltrim($relative, '/');

        if (!is_file($file)) {
            throw new RuntimeException("DENOVA UI component '{$name}' not found at '{$file}'.");
        }

        $render = static function (string $__file, array $__props): string {
            extract($__props, EXTR_SKIP);
            ob_start();
            try {
                require $__file;
                $out = ob_get_clean();
                return $out === false ? '' : $out;
            } catch (Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        return $render($file, $props);
    }
}

if (!function_exists('HtmlAttrs')) {
    /**
     * Build a safely escaped HTML attribute string from an associative array.
     *
     * @param array<string, string|int|float|bool|null> $attributes
     */
    function HtmlAttrs(array $attributes): string
    {
        $parts = [];
        foreach ($attributes as $key => $value) {
            if ($value === null || $value === false) {
                continue;
            }
            $safeKey = preg_replace('/[^a-zA-Z0-9_:-]/', '', (string) $key);
            if ($safeKey === null || $safeKey === '') {
                continue;
            }
            if ($value === true) {
                $parts[] = $safeKey;
            } else {
                $parts[] = $safeKey . '="' . Escape($value) . '"';
            }
        }
        return implode(' ', $parts);
    }
}
