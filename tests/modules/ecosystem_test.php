<?php

declare(strict_types=1);

use Denova\Core\Request;
use Denova\Core\Response;

return [
    'Cache module supports memory and file drivers, Remember, Delete, and Clear' => function (): void {
        DenovaReset();
        UseModule('cache');
        CacheReset();

        // Memory driver
        CacheConfigure(['driver' => 'memory', 'default_ttl' => 60]);
        Assert::false(CacheHas('greeting'));
        Assert::same('fallback', CacheGet('greeting', 'fallback'));

        CacheSet('greeting', ['msg' => 'halo']);
        Assert::true(CacheHas('greeting'));
        Assert::same(['msg' => 'halo'], CacheGet('greeting'));

        $calls = 0;
        $v1 = CacheRemember('computed', 60, static function () use (&$calls): int {
            $calls++;
            return 42;
        });
        $v2 = CacheRemember('computed', 60, static function () use (&$calls): int {
            $calls++;
            return 99;
        });
        Assert::same(42, $v1);
        Assert::same(42, $v2);
        Assert::same(1, $calls);

        Assert::true(CacheDelete('greeting'));
        Assert::false(CacheHas('greeting'));
        Assert::same(1, CacheClear());

        // File driver + path traversal safety via hashed keys
        $tmpDir = sys_get_temp_dir() . '/denova_cache_test_' . bin2hex(random_bytes(4));
        try {
            CacheConfigure(['driver' => 'file', 'directory' => $tmpDir, 'default_ttl' => 60]);
            Assert::true(CacheSet('../../weird/key', 'safe-value'));
            Assert::same('safe-value', CacheGet('../../weird/key'));
            $files = glob($tmpDir . '/*.cache.json') ?: [];
            Assert::same(1, count($files));
            Assert::same(1, CacheClear());
            Assert::false(CacheHas('../../weird/key'));
        } finally {
            @rmdir($tmpDir);
        }
    },

    'API module returns consistent envelopes, pagination, CORS headers, and rate limits' => function (): void {
        DenovaReset();
        UseModule('api');
        ApiRateLimitReset();

        $ok = ApiSuccess(['id' => 1], 'Created', 201);
        Assert::same(201, $ok->status());
        Assert::same('{"ok":true,"message":"Created","data":{"id":1}}', $ok->body());

        $err = ApiError('Invalid input', 422, ['email' => ['Required']]);
        Assert::same(422, $err->status());
        $decodedErr = json_decode($err->body(), true);
        Assert::false($decodedErr['ok']);
        Assert::same(['email' => ['Required']], $decodedErr['errors']);

        $page = ApiPaginate(['a', 'b'], 25, 2, 10);
        $decodedPage = json_decode($page->body(), true);
        Assert::same(2, $decodedPage['meta']['page']);
        Assert::same(3, $decodedPage['meta']['total_pages']);
        Assert::true($decodedPage['meta']['has_next']);
        Assert::true($decodedPage['meta']['has_prev']);

        $app = DenovaApp();
        $cors = ApiCorsMiddleware(['https://app.example.com'], ['GET', 'POST', 'OPTIONS']);
        $app->router->add('OPTIONS', '/v1/items', static fn (): Response => Response::text(''), [$cors]);
        $app->router->add('GET', '/v1/items', static fn (): Response => Response::json(['items' => []]), [
            $cors,
            ApiRateLimitMiddleware(2, 60),
        ]);

        $preflight = $app->handle(new Request('OPTIONS', '/v1/items', [], [], ['Origin' => 'https://app.example.com']));
        Assert::same(204, $preflight->status());
        Assert::same('https://app.example.com', $preflight->getHeader('Access-Control-Allow-Origin'));

        $r1 = $app->handle(new Request('GET', '/v1/items', [], [], ['Origin' => 'https://app.example.com']));
        $r2 = $app->handle(new Request('GET', '/v1/items', [], [], ['Origin' => 'https://app.example.com']));
        $r3 = $app->handle(new Request('GET', '/v1/items', [], [], ['Origin' => 'https://app.example.com']));
        Assert::same(200, $r1->status());
        Assert::same('1', $r1->getHeader('X-RateLimit-Remaining'));
        Assert::same(200, $r2->status());
        Assert::same('0', $r2->getHeader('X-RateLimit-Remaining'));
        Assert::same(429, $r3->status());
    },

    'Email module logs messages safely and blocks CRLF header injection' => function (): void {
        DenovaReset();
        UseModule('email');

        $tmpMailLog = sys_get_temp_dir() . '/denova_mail_' . bin2hex(random_bytes(4)) . '.log';
        try {
            EmailConfigure([
                'driver' => 'log',
                'from_address' => 'noreply@denova.dev',
                'from_name' => 'DENOVA',
                'log_file' => $tmpMailLog,
            ]);

            $result = SendEmail('budi@example.com', 'Selamat Datang', 'Halo Budi, akun Anda siap.');
            Assert::true($result['ok']);
            Assert::same('log', $result['driver']);
            Assert::true(is_file($tmpMailLog));

            $content = (string) file_get_contents($tmpMailLog);
            Assert::contains('budi@example.com', $content);
            Assert::contains('Selamat Datang', $content);

            Assert::throws(InvalidArgumentException::class, static fn () => SendEmail('not-an-email', 'Hi', 'Body'));
            Assert::throws(InvalidArgumentException::class, static fn () => SendEmail("a@b.com", "Bad\r\nBcc: evil@x.com", 'Body'));
            Assert::throws(InvalidArgumentException::class, static fn () => SendEmail('a@b.com', 'Ok', 'Body', ['X-Test' => "1\nInjected: 2"]));
        } finally {
            @unlink($tmpMailLog);
        }
    },
];
