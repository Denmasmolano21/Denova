<?php

declare(strict_types=1);

/**
 * Community DENOVA Extension: slugger
 * Loaded via denova-module.json custom entry path ("src/bootstrap.php").
 */

if (!function_exists('SluggerMake')) {
    function SluggerMake(string $text, string $separator = '-'): string
    {
        $clean = strtolower(trim($text));
        $clean = (string) preg_replace('/[^a-z0-9\s_-]+/', '', $clean);
        $clean = (string) preg_replace('/[\s_-]+/', $separator, $clean);
        return trim($clean, $separator);
    }
}

return static function (\Denova\Core\Application $app): void {
    $app->logger->log("Extension 'slugger' bootstrapped successfully.", 'INFO');
};
