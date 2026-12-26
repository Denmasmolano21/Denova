<?php

declare(strict_types=1);

use Denova\Core\Request;
use Denova\Core\Response;

return [
    'Middleware presets add security headers, log requests, enforce CSRF, and require JSON' => function (): void {
        $app = DenovaReset(['app' => ['debug' => false]]);
        UseModule('middleware');

        $app->addMiddleware(SecurityHeadersMiddleware());
        $app->addMiddleware(RequestLoggerMiddleware());

        $app->router->add('POST', '/form', static fn (): Response => Response::text('submitted'), [
            CsrfMiddleware('_csrf'),
        ]);
        $app->router->add('POST', '/api/data', static fn (): Response => Response::json(['saved' => true]), [
            RequireJsonMiddleware(),
        ]);

        // Blocked POST without CSRF
        $noCsrf = $app->handle(new Request('POST', '/form'));
        Assert::same(419, $noCsrf->status());
        Assert::same('nosniff', $noCsrf->getHeader('X-Content-Type-Options'));
        Assert::same('DENY', $noCsrf->getHeader('X-Frame-Options'));
        GetAlerts(); // drain alert

        // Allowed POST with CSRF header
        $withCsrf = $app->handle(new Request('POST', '/form', [], [], ['X-CSRF-Token' => CsrfToken()]));
        Assert::same(200, $withCsrf->status());
        Assert::same('submitted', $withCsrf->body());

        // RequireJson blocks non-JSON body with 415
        $nonJson = $app->handle(new Request('POST', '/api/data', [], ['a' => 'b'], ['Content-Type' => 'application/x-www-form-urlencoded']));
        Assert::same(415, $nonJson->status());

        // RequireJson allows application/json
        $jsonOk = $app->handle(new Request('POST', '/api/data', [], ['a' => 'b'], ['Content-Type' => 'application/json']));
        Assert::same(200, $jsonOk->status());

        // RequestLogger recorded entries
        Assert::same(4, count($app->logger->records()));
        Assert::contains('POST /api/data -> 200', $app->logger->records()[3]['message']);
    },

    'Notification module supports in_app, log, and email channels with read tracking' => function (): void {
        DenovaReset();
        UseModule('email');
        UseModule('notification');
        ClearNotifications();
        EmailConfigure(['driver' => 'log']);

        $res = Notify('user@example.com', 'Halo', 'Selamat datang di DENOVA v0.2.0', 'success', ['in_app', 'log', 'email']);
        Assert::true($res['delivered']['in_app']);
        Assert::true($res['delivered']['log']);
        Assert::true($res['delivered']['email']);

        Assert::same(1, NotificationCount('user@example.com', true));
        Assert::same(0, NotificationCount('other@example.com', true));

        $list = GetNotifications('user@example.com');
        Assert::same('Halo', $list[0]['title']);
        Assert::false($list[0]['read']);

        Assert::true(MarkNotificationRead($res['id']));
        Assert::same(0, NotificationCount('user@example.com', true));
        Assert::same(1, NotificationCount('user@example.com', false));

        Assert::throws(InvalidArgumentException::class, static fn () => Notify('u@x.com', 'T', 'M', 'invalid'));
        Assert::throws(InvalidArgumentException::class, static fn () => Notify('u@x.com', 'T', 'M', 'info', ['sms']));

        Assert::same(1, ClearNotifications('user@example.com'));
        Assert::same(0, NotificationCount());
    },
];
