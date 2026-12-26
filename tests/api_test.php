<?php

declare(strict_types=1);

use Denova\Core\Request;

return [
    'Public API supports CreateRoute, ShowPage, OnWebStart, Redirect, and JsonResponse' => function (): void {
        $tmpDir = sys_get_temp_dir() . '/denova_api_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/pages', 0755, true);
        file_put_contents($tmpDir . '/pages/home.php', '<h1>Halo <?= Escape($name) ?></h1>');

        try {
            $app = DenovaReset([
                'app' => [
                    'base_path' => $tmpDir,
                    'pages_path' => $tmpDir . '/pages',
                ],
            ], $tmpDir);

            $started = false;
            OnWebStart(static function () use (&$started): void {
                $started = true;
                DenovaLog('DENOVA website started');
            });

            CreateRoute('GET', '/', static function (): void {
                ShowPage('home', ['name' => 'DENOVA']);
            });

            CreateRoute('POST', '/submit', static function (): void {
                ShowAlert('Data berhasil disimpan!', 'success');
                Redirect('/done');
            });

            CreateRoute('GET', '/api/hello/{who}', static function ($request): void {
                JsonResponse(['hello' => $request->param('who')]);
            });

            $resHome = $app->handle(new Request('GET', '/'));
            Assert::true($started);
            Assert::same(200, $resHome->status());
            Assert::contains('<h1>Halo DENOVA</h1>', $resHome->body());

            $resSubmit = $app->handle(new Request('POST', '/submit'));
            Assert::same(302, $resSubmit->status());
            Assert::same('/done', $resSubmit->getHeader('Location'));
            Assert::same('Data berhasil disimpan!', GetAlerts()[0]['message']);

            $resJson = $app->handle(new Request('GET', '/api/hello/Budi'));
            Assert::same(200, $resJson->status());
            Assert::same('{"hello":"Budi"}', $resJson->body());
        } finally {
            @unlink($tmpDir . '/pages/home.php');
            @rmdir($tmpDir . '/pages');
            @rmdir($tmpDir);
        }
    },

    'CSRF helpers generate and verify tokens securely' => function (): void {
        $token = CsrfToken();
        Assert::same(64, strlen($token));
        Assert::true(VerifyCsrf($token));
        Assert::false(VerifyCsrf('invalid'));
        Assert::false(VerifyCsrf(''));
        Assert::contains($token, CsrfField());
    },
];
