<?php

declare(strict_types=1);

/**
 * Minimal assertion helper for DENOVA zero-dependency test runner.
 */
final class Assert
{
    public static int $assertions = 0;

    public static function true(bool $condition, string $message = 'Expected true'): void
    {
        self::$assertions++;
        if (!$condition) {
            throw new RuntimeException("Assertion failed: {$message}");
        }
    }

    public static function false(bool $condition, string $message = 'Expected false'): void
    {
        self::true(!$condition, $message);
    }

    public static function same(mixed $expected, mixed $actual, string $message = ''): void
    {
        self::$assertions++;
        if ($expected !== $actual) {
            $exp = var_export($expected, true);
            $act = var_export($actual, true);
            $prefix = $message !== '' ? "{$message} — " : '';
            throw new RuntimeException("Assertion failed: {$prefix}Expected {$exp}, got {$act}");
        }
    }

    public static function contains(string $needle, string $haystack, string $message = ''): void
    {
        self::$assertions++;
        if (!str_contains($haystack, $needle)) {
            $prefix = $message !== '' ? "{$message} — " : '';
            throw new RuntimeException("Assertion failed: {$prefix}Expected string to contain '{$needle}'");
        }
    }

    public static function notContains(string $needle, string $haystack, string $message = ''): void
    {
        self::$assertions++;
        if (str_contains($haystack, $needle)) {
            $prefix = $message !== '' ? "{$message} — " : '';
            throw new RuntimeException("Assertion failed: {$prefix}Expected string NOT to contain '{$needle}'");
        }
    }

    public static function throws(string $expectedClass, callable $fn, string $message = ''): void
    {
        self::$assertions++;
        try {
            $fn();
        } catch (Throwable $e) {
            if ($e instanceof $expectedClass) {
                return;
            }
            throw new RuntimeException(
                "Assertion failed: Expected exception {$expectedClass}, got " . $e::class . " ({$e->getMessage()})"
            );
        }

        $prefix = $message !== '' ? "{$message} — " : '';
        throw new RuntimeException("Assertion failed: {$prefix}Expected exception {$expectedClass} to be thrown.");
    }
}
