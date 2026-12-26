<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/denova.php';
require_once __DIR__ . '/Assert.php';

$testFiles = array_merge(
    glob(__DIR__ . '/core/*_test.php') ?: [],
    glob(__DIR__ . '/modules/*_test.php') ?: [],
    glob(__DIR__ . '/*_test.php') ?: []
);
sort($testFiles);

$passed = 0;
$failed = 0;
$failures = [];

echo 'DENOVA Test Runner (v' . \Denova\Core\Application::VERSION . ')' . PHP_EOL;
echo str_repeat('=', 56) . PHP_EOL;

foreach ($testFiles as $file) {
    $suite = require $file;
    if (!is_array($suite)) {
        continue;
    }

    $relative = str_replace(dirname(__DIR__) . '/', '', $file);
    foreach ($suite as $name => $testFn) {
        try {
            $testFn();
            $passed++;
            echo "  [PASS] {$relative} :: {$name}" . PHP_EOL;
        } catch (Throwable $e) {
            $failed++;
            $failures[] = "{$relative} :: {$name} -> {$e->getMessage()}";
            echo "  [FAIL] {$relative} :: {$name}" . PHP_EOL;
        }
    }
}

echo str_repeat('=', 56) . PHP_EOL;
echo sprintf("Total: %d passed, %d failed, %d assertions" . PHP_EOL, $passed, $failed, Assert::$assertions);

if ($failed > 0) {
    echo PHP_EOL . "Failures:" . PHP_EOL;
    foreach ($failures as $failure) {
        echo "  - {$failure}" . PHP_EOL;
    }
    exit(1);
}

exit(0);
