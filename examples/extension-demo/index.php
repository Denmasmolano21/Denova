<?php

declare(strict_types=1);

/**
 * DENOVA Extension Demo
 * Demonstrates loading a community extension using denova-module.json.
 *
 * Run:
 *   cd examples/extension-demo
 *   php ../../cli/denova serve 127.0.0.1:8082
 */

require_once dirname(__DIR__, 2) . '/denova.php';

DenovaConfig([
    'app' => [
        'name' => 'DENOVA Extension Demo',
        'base_path' => __DIR__,
    ],
    'modules' => [
        'paths' => [
            __DIR__ . '/modules',
            dirname(__DIR__, 2) . '/modules',
        ],
    ],
]);

UseModule('slugger');

CreateRoute('GET', '/', function (): void {
    $info = DenovaApp()->modules->info('slugger');
    JsonResponse([
        'ok' => true,
        'extension' => $info['metadata'] ?? null,
        'example' => SluggerMake('Halo Dunia dari DENOVA v0.3.1!'),
    ]);
});

CreateRoute('GET', '/slug', function ($request): void {
    $text = (string) $request->input('text', 'DENOVA Build the Web');
    JsonResponse([
        'ok' => true,
        'input' => $text,
        'slug' => SluggerMake($text),
    ]);
});

RunWeb();
