<?php

declare(strict_types=1);

/**
 * DENOVA Mini Blog Showcase (v0.4.0)
 * Combines:
 * - .env loader (LoadEnv / Env)
 * - Migrations (DatabaseMigrate)
 * - Authentication (AuthRegister / AuthAttempt / AuthRequireMiddleware)
 * - Route Groups (CreateGroup) + Controller Binding ([PostController::class, 'method'])
 * - Query Builder joins, groupBy, having (DatabaseQuery)
 * - Community Extension (slugger via denova-module.json)
 *
 * Run:
 *   cd examples/blog
 *   cp .env.example .env   # optional
 *   php ../../cli/denova serve 127.0.0.1:8083
 */

require_once dirname(__DIR__, 2) . '/denova.php';
require_once __DIR__ . '/controllers/PostController.php';

LoadEnv(__DIR__ . '/.env');

$dbSetting = (string) Env('DB_DATABASE', 'storage/blog.sqlite');
$dbPath = $dbSetting === ':memory:' || str_starts_with($dbSetting, '/')
    ? $dbSetting
    : __DIR__ . '/' . ltrim($dbSetting, '/');

DenovaConfig([
    'app' => [
        'name' => (string) Env('APP_NAME', 'DENOVA Mini Blog'),
        'env' => (string) Env('APP_ENV', 'development'),
        'debug' => (bool) Env('APP_DEBUG', true),
        'base_path' => __DIR__,
        'pages_path' => __DIR__ . '/pages',
        'layout' => 'layout',
        'log_file' => __DIR__ . '/storage/blog.log',
    ],
    'modules' => [
        'paths' => [
            __DIR__ . '/modules',
            dirname(__DIR__, 2) . '/modules',
        ],
    ],
]);

UseModule('ui');
UseModule('validation');
UseModule('session');
UseModule('database');
UseModule('authentication');
UseModule('middleware');
UseModule('api');
UseModule('slugger');

SessionStart([
    'secure' => (bool) Env('SESSION_SECURE', false),
]);

UseMiddleware(SecurityHeadersMiddleware());

OnWebStart(function () use ($dbPath): void {
    DatabaseConnect([
        'driver' => (string) Env('DB_DRIVER', 'sqlite'),
        'database' => $dbPath,
    ]);
    AuthEnsureTable();
    DatabaseMigrate(__DIR__ . '/migrations');
});

// Public Web Routes
CreateRoute('GET', '/', function (): void {
    $posts = DatabaseQuery('posts')
        ->select(
            'posts.id',
            'posts.slug',
            'posts.title',
            'posts.body',
            'posts.created_at',
            'users.name AS author_name'
        )
        ->leftJoin('users', 'posts.author_id', '=', 'users.id')
        ->where('posts.published', 1)
        ->orderBy('posts.id', 'DESC')
        ->get();

    $authors = DatabaseQuery('users')
        ->select('users.id', 'users.name', 'COUNT(posts.id) AS post_count')
        ->leftJoin('posts', 'posts.author_id', '=', 'users.id')
        ->groupBy('users.id', 'users.name')
        ->having('COUNT(posts.id)', '>=', 1)
        ->orderBy('post_count', 'DESC')
        ->get();

    ShowPage('home', [
        'title' => (string) DenovaConfig('app.name'),
        'posts' => $posts,
        'authors' => $authors,
    ]);
});

CreateRoute('GET', '/posts/{slug}', function ($request): void {
    $slug = (string) ($request->param('slug') ?? '');
    $post = DatabaseQuery('posts')
        ->select(
            'posts.id',
            'posts.slug',
            'posts.title',
            'posts.body',
            'posts.created_at',
            'users.name AS author_name'
        )
        ->leftJoin('users', 'posts.author_id', '=', 'users.id')
        ->where('posts.slug', $slug)
        ->where('posts.published', 1)
        ->first();

    if ($post === null) {
        ShowPage('not_found', ['title' => 'Artikel Tidak Ditemukan', 'path' => $request->path], 404);
        return;
    }

    ShowPage('post', ['title' => $post['title'], 'post' => $post]);
});

// Auth Routes
CreateRoute('GET', '/login', fn () => ShowPage('login', ['title' => 'Masuk']));
CreateRoute('POST', '/login', function ($request): void {
    if (!VerifyCsrf($request->input('_csrf'))) {
        Abort(419, 'Token CSRF tidak valid.');
    }

    $result = Validate($request->all(), [
        'email' => 'required|email',
        'password' => 'required|string',
    ]);
    if (!$result['valid']) {
        ShowAlert('Periksa kembali email dan password Anda.', 'error');
        ShowPage('login', ['title' => 'Masuk', 'old' => $request->all()], 422);
        return;
    }

    $auth = AuthAttempt($result['data']['email'], $result['data']['password']);
    if (!$auth['ok']) {
        ShowAlert($auth['error'], 'error');
        ShowPage('login', ['title' => 'Masuk', 'old' => $request->all()], 401);
        return;
    }

    ShowAlert('Berhasil masuk!', 'success');
    Redirect('/write');
});

CreateRoute('GET', '/register', fn () => ShowPage('register', ['title' => 'Daftar Akun']));
CreateRoute('POST', '/register', function ($request): void {
    if (!VerifyCsrf($request->input('_csrf'))) {
        Abort(419, 'Token CSRF tidak valid.');
    }

    $result = Validate($request->all(), [
        'name' => 'required|string|min:2|max:80',
        'email' => 'required|email',
        'password' => 'required|string|min:8',
    ]);
    if (!$result['valid']) {
        ShowAlert('Data registrasi belum valid.', 'error');
        ShowPage('register', ['title' => 'Daftar Akun', 'old' => $request->all()], 422);
        return;
    }

    $created = AuthRegister($result['data']['email'], $result['data']['password'], $result['data']['name']);
    if (!$created['ok']) {
        ShowAlert($created['error'], 'error');
        ShowPage('register', ['title' => 'Daftar Akun', 'old' => $request->all()], 409);
        return;
    }

    AuthAttempt($result['data']['email'], $result['data']['password']);
    ShowAlert('Akun berhasil dibuat!', 'success');
    Redirect('/write');
});

CreateRoute('POST', '/logout', function ($request): void {
    if (!VerifyCsrf($request->input('_csrf'))) {
        Abort(419, 'Token CSRF tidak valid.');
    }
    AuthLogout();
    ShowAlert('Anda telah keluar.', 'info');
    Redirect('/');
});

// Protected Author Routes Group
CreateGroup('/write', [AuthRequireMiddleware('/login')], function (): void {
    CreateRoute('GET', '/', function (): void {
        ShowPage('editor', ['title' => 'Tulis Artikel Baru']);
    });

    CreateRoute('POST', '/', function ($request): void {
        if (!VerifyCsrf($request->input('_csrf'))) {
            Abort(419, 'Token CSRF tidak valid.');
        }

        $result = Validate($request->all(), [
            'title' => 'required|string|min:3|max:180',
            'body' => 'required|string|min:10',
        ]);
        if (!$result['valid']) {
            ShowAlert('Judul minimal 3 karakter dan isi minimal 10 karakter.', 'error');
            ShowPage('editor', ['title' => 'Tulis Artikel Baru', 'old' => $request->all()], 422);
            return;
        }

        $user = AuthUser();
        $baseSlug = SluggerMake($result['data']['title']);
        if ($baseSlug === '') {
            $baseSlug = 'post-' . time();
        }
        $slug = $baseSlug;
        if (DatabaseQuery('posts')->where('slug', $slug)->exists()) {
            $slug = $baseSlug . '-' . substr(bin2hex(random_bytes(2)), 0, 4);
        }

        DatabaseQuery('posts')->insert([
            'author_id' => (int) ($user['id'] ?? 0),
            'slug' => $slug,
            'title' => $result['data']['title'],
            'body' => $result['data']['body'],
            'published' => 1,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        ShowAlert('Artikel berhasil dipublikasikan!', 'success');
        Redirect('/posts/' . $slug);
    });
});

// REST API Group with Controller Binding
CreateGroup('/api', [ApiCorsMiddleware()], function (): void {
    CreateRoute('GET', '/posts', [PostController::class, 'index']);
    CreateRoute('GET', '/posts/{slug}', [PostController::class, 'show']);
    CreateRoute('GET', '/authors', [PostController::class, 'authors']);
});

OnRouteNotFound(function ($request): void {
    if (str_starts_with($request->path, '/api/')) {
        ApiError('Endpoint not found.', 404);
        return;
    }
    ShowPage('not_found', ['title' => '404 Not Found', 'path' => $request->path], 404);
});

RunWeb();
