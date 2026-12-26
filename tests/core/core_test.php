<?php

declare(strict_types=1);

use Denova\Core\Application;
use Denova\Core\Config;
use Denova\Core\Logger;
use Denova\Core\Request;
use Denova\Core\Response;
use Denova\Core\Router;
use Denova\Core\View;

return [
    'Config supports dot notation get, set, has, and merge' => function (): void {
        $config = new Config(['app' => ['name' => 'DENOVA', 'debug' => true]]);
        Assert::same('DENOVA', $config->get('app.name'));
        Assert::true($config->has('app.debug'));
        Assert::false($config->has('app.missing'));
        Assert::same('fallback', $config->get('app.missing', 'fallback'));

        $config->set('db.driver', 'sqlite');
        Assert::same('sqlite', $config->get('db.driver'));

        $config->merge(['app' => ['debug' => false]]);
        Assert::false((bool) $config->get('app.debug'));
        Assert::same('DENOVA', $config->get('app.name'));
    },

    'Request normalizes path, reads params, headers, and input precedence' => function (): void {
        $req = new Request(
            'post',
            '/notes/42/?tab=all',
            ['tab' => 'all', 'title' => 'from-query'],
            ['title' => 'from-body'],
            ['X-Custom' => 'denova', 'Accept' => 'application/json']
        );
        Assert::same('POST', $req->method);
        Assert::same('/notes/42', $req->path);
        Assert::same('from-body', $req->input('title'));
        Assert::same('all', $req->input('tab'));
        Assert::same('denova', $req->header('x-custom'));
        Assert::true($req->expectsJson());

        $withParams = $req->withParams(['id' => '42']);
        Assert::same('42', $withParams->param('id'));
        Assert::same(null, $req->param('id'));
    },

    'Response blocks CRLF headers and external redirects by default' => function (): void {
        $safe = Response::redirect('/dashboard');
        Assert::same(302, $safe->status());
        Assert::same('/dashboard', $safe->getHeader('Location'));

        Assert::throws(InvalidArgumentException::class, static fn () => Response::redirect('https://evil.example'));
        Assert::throws(InvalidArgumentException::class, static fn () => Response::redirect("javascript:alert(1)"));
        Assert::throws(InvalidArgumentException::class, static fn () => Response::redirect("/ok\r\nSet-Cookie: bad=1"));

        $ext = Response::redirect('https://example.org', 301, true);
        Assert::same(301, $ext->status());
        Assert::same('https://example.org', $ext->getHeader('Location'));
    },

    'Router matches static, dynamic params, 404, and 405' => function (): void {
        $router = new Router();
        $router->add('GET', '/', static fn () => 'home');
        $router->add('GET', '/users/{id}/posts/{slug}', static fn () => 'post');
        $router->add('POST', '/notes', static fn () => 'create');

        $home = $router->match('GET', '/');
        Assert::same('found', $home['status']);

        $post = $router->match('GET', '/users/7/posts/hello%20world');
        Assert::same('found', $post['status']);
        Assert::same(['id' => '7', 'slug' => 'hello world'], $post['params']);

        $notAllowed = $router->match('GET', '/notes');
        Assert::same('method_not_allowed', $notAllowed['status']);
        Assert::same(['POST'], $notAllowed['allowed']);

        $missing = $router->match('GET', '/does-not-exist');
        Assert::same('not_found', $missing['status']);
    },

    'Logger records structured entries and validates log level' => function (): void {
        $captured = '';
        $logger = new Logger(null, static function (string $line) use (&$captured): void {
            $captured .= $line;
        });

        $logger->log('Started', 'info', ['env' => 'test']);
        Assert::same(1, count($logger->records()));
        Assert::same('INFO', $logger->records()[0]['level']);
        Assert::contains('Started', $captured);
        Assert::contains('"env":"test"', $captured);

        Assert::throws(InvalidArgumentException::class, static fn () => $logger->log('Oops', 'INVALID'));
    },

    'View renders page inside layout and blocks path traversal' => function (): void {
        $tmpDir = sys_get_temp_dir() . '/denova_view_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0755, true);
        file_put_contents($tmpDir . '/layout.php', '<main><?= $content ?></main>');
        file_put_contents($tmpDir . '/home.php', '<h1><?= Escape($title) ?></h1>');

        try {
            $view = new View($tmpDir, 'layout');
            $html = $view->render('home', ['title' => '<script>x</script>']);
            Assert::same('<main><h1>&lt;script&gt;x&lt;/script&gt;</h1></main>', $html);
            Assert::throws(RuntimeException::class, static fn () => $view->render('../etc/passwd'));
        } finally {
            @unlink($tmpDir . '/layout.php');
            @unlink($tmpDir . '/home.php');
            @rmdir($tmpDir);
        }
    },

    'Application hides exception details when debug is false' => function (): void {
        $app = new Application(['app' => ['debug' => false]]);
        $app->router->add('GET', '/boom', static function (): void {
            throw new RuntimeException('SECRET_DB_PASSWORD_LEAK');
        });

        $res = $app->handle(new Request('GET', '/boom'));
        Assert::same(500, $res->status());
        Assert::notContains('SECRET_DB_PASSWORD_LEAK', $res->body());
        Assert::contains('Internal Server Error', $res->body());
    },

    'Application runs lifecycle events in documented order' => function (): void {
        $events = [];
        $app = new Application();
        $app->on('OnWebStart', static function () use (&$events): void { $events[] = 'start'; });
        $app->on('OnWebReady', static function () use (&$events): void { $events[] = 'ready'; });
        $app->on('OnRequest', static function () use (&$events): void { $events[] = 'request'; });
        $app->on('OnWebShutdown', static function () use (&$events): void { $events[] = 'shutdown'; });

        $app->router->add('GET', '/ping', static function () use (&$events): Response {
            $events[] = 'route';
            return Response::text('pong');
        });

        $res = $app->handle(new Request('GET', '/ping'));
        Assert::same('pong', $res->body());
        Assert::same(['start', 'ready', 'request', 'route', 'shutdown'], $events);
    },
];
