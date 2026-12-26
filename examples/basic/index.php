<?php

declare(strict_types=1);

/**
 * DENOVA Basic Example — Notes, Auth & Upload Demo
 * Demonstrates bootstrap, callbacks, routing, pages, alerts, validation, CSRF, SQLite, auth, and upload.
 */

require_once dirname(__DIR__, 2) . '/denova.php';

DenovaConfig([
    'app' => [
        'name' => 'DENOVA Notes Demo',
        'env' => 'development',
        'debug' => true,
        'base_path' => __DIR__,
        'pages_path' => __DIR__ . '/pages',
        'layout' => 'layout',
        'log_file' => __DIR__ . '/storage/app.log',
    ],
]);

UseModule('ui');
UseModule('session');
UseModule('validation');
UseModule('database');
UseModule('authentication');
UseModule('upload');

SessionStart();

UploadConfigure([
    'directory' => __DIR__ . '/storage/uploads',
    'max_bytes' => 2 * 1024 * 1024, // 2 MB
]);

OnWebStart(function (): void {
    DatabaseConnect([
        'driver' => 'sqlite',
        'database' => __DIR__ . '/storage/demo.sqlite',
    ]);

    DatabaseExecute(
        'CREATE TABLE IF NOT EXISTS notes (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            body TEXT NOT NULL,
            created_at TEXT NOT NULL
        )'
    );

    AuthEnsureTable();

    DatabaseExecute(
        'CREATE TABLE IF NOT EXISTS uploads (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            filename TEXT NOT NULL,
            original_name TEXT NOT NULL,
            mime TEXT NOT NULL,
            size INTEGER NOT NULL,
            created_at TEXT NOT NULL
        )'
    );

    DenovaLog('DENOVA website started');
});

OnWebReady(function (): void {
    $count = DatabaseGet('SELECT COUNT(*) AS total FROM notes');
    if ((int) ($count['total'] ?? 0) === 0) {
        DatabaseInsert('notes', [
            'title' => 'Selamat datang di DENOVA',
            'body' => 'Aplikasi contoh ini menggunakan SQLite, validasi server-side, proteksi CSRF, autentikasi, upload aman, dan sistem modul DENOVA.',
            'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
    }
});

OnRouteNotFound(function ($request): void {
    ShowPage('not_found', [
        'title' => '404 — Halaman Tidak Ditemukan',
        'path' => $request->path,
    ], 404);
});

CreateRoute('GET', '/', function (): void {
    $totalRow = DatabaseGet('SELECT COUNT(*) AS total FROM notes');
    $modules = GetModules();
    $routes = DenovaApp()->router->list();

    ShowPage('home', [
        'title' => 'Beranda — DENOVA',
        'noteCount' => (int) ($totalRow['total'] ?? 0),
        'moduleCount' => count($modules),
        'routeCount' => count($routes),
    ]);
});

CreateRoute('GET', '/notes', function (): void {
    $notes = DatabaseGetAll('SELECT id, title, body, created_at FROM notes ORDER BY id DESC');

    ShowPage('notes', [
        'title' => 'Catatan — DENOVA',
        'notes' => $notes,
        'errors' => SessionGetFlash('errors', []),
        'old' => SessionGetFlash('old', []),
    ]);
});

CreateRoute('POST', '/notes', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid. Silakan coba lagi.', 'error');
        Redirect('/notes');
        return;
    }

    $result = Validate($request->all(), [
        'title' => 'required|string|min:3|max:120',
        'body' => 'required|string|min:5|max:1000',
    ]);

    if (!$result['valid']) {
        SessionFlash('errors', $result['errors']);
        SessionFlash('old', $request->all());
        ShowAlert('Periksa kembali isian formulir Anda.', 'warning');
        Redirect('/notes');
        return;
    }

    DatabaseInsert('notes', [
        'title' => $result['data']['title'],
        'body' => $result['data']['body'],
        'created_at' => gmdate('Y-m-d H:i:s'),
    ]);

    DenovaLog('Note created', 'INFO', ['title' => $result['data']['title']]);
    ShowAlert('Catatan berhasil disimpan!', 'success');
    Redirect('/notes');
});

CreateRoute('POST', '/notes/{id}/delete', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/notes');
        return;
    }

    $id = (int) ($request->param('id') ?? 0);
    if ($id <= 0) {
        ShowAlert('ID catatan tidak valid.', 'error');
        Redirect('/notes');
        return;
    }

    $deleted = DatabaseDelete('notes', ['id' => $id]);
    if ($deleted > 0) {
        ShowAlert('Catatan berhasil dihapus.', 'success');
    } else {
        ShowAlert('Catatan tidak ditemukan.', 'warning');
    }
    Redirect('/notes');
});

// Authentication Routes
CreateRoute('GET', '/register', function (): void {
    if (AuthCheck()) {
        Redirect('/account');
        return;
    }
    ShowPage('register', [
        'title' => 'Daftar — DENOVA',
        'old' => SessionGetFlash('old', []),
    ]);
});

CreateRoute('POST', '/register', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/register');
        return;
    }

    $name = (string) $request->input('name', '');
    $email = (string) $request->input('email', '');
    $password = (string) $request->input('password', '');

    $reg = AuthRegister($email, $password, $name);
    if (!$reg['ok']) {
        SessionFlash('old', ['name' => $name, 'email' => $email]);
        ShowAlert((string) $reg['error'], 'error');
        Redirect('/register');
        return;
    }

    AuthLoginById($reg['user']['id']);
    DenovaLog('User registered', 'INFO', ['email' => $reg['user']['email']]);
    ShowAlert('Akun berhasil dibuat dan Anda sudah masuk!', 'success');
    Redirect('/account');
});

CreateRoute('GET', '/login', function (): void {
    if (AuthCheck()) {
        Redirect('/account');
        return;
    }
    ShowPage('login', [
        'title' => 'Masuk — DENOVA',
        'old' => SessionGetFlash('old', []),
    ]);
});

CreateRoute('POST', '/login', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/login');
        return;
    }

    $email = (string) $request->input('email', '');
    $password = (string) $request->input('password', '');

    if (!AuthAttempt($email, $password)) {
        SessionFlash('old', ['email' => $email]);
        ShowAlert('Email atau password tidak sesuai.', 'error');
        Redirect('/login');
        return;
    }

    ShowAlert('Berhasil masuk!', 'success');
    Redirect('/account');
});

CreateRoute('POST', '/logout', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/account');
        return;
    }

    AuthLogout();
    ShowAlert('Anda telah keluar.', 'info');
    Redirect('/');
});

// Protected Account & File Upload Routes
CreateRoute('GET', '/account', function (): void {
    $user = AuthUser();
    $files = DatabaseGetAll(
        'SELECT id, filename, original_name, mime, size, created_at FROM uploads WHERE user_id = :uid ORDER BY id DESC',
        [':uid' => $user['id']]
    );

    ShowPage('account', [
        'title' => 'Akun & File — DENOVA',
        'user' => $user,
        'files' => $files,
    ]);
}, [AuthRequireMiddleware('/login')]);

CreateRoute('POST', '/account/upload', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/account');
        return;
    }

    $file = $_FILES['document'] ?? null;
    if (!is_array($file)) {
        ShowAlert('Pilih file terlebih dahulu.', 'warning');
        Redirect('/account');
        return;
    }

    $saved = UploadStore($file);
    if (!$saved['ok']) {
        ShowAlert((string) $saved['error'], 'error');
        Redirect('/account');
        return;
    }

    $user = AuthUser();
    DatabaseInsert('uploads', [
        'user_id' => $user['id'],
        'filename' => $saved['filename'],
        'original_name' => $saved['original_name'],
        'mime' => $saved['mime'],
        'size' => $saved['size'],
        'created_at' => gmdate('Y-m-d H:i:s'),
    ]);

    ShowAlert('File berhasil diunggah dengan aman!', 'success');
    Redirect('/account');
}, [AuthRequireMiddleware('/login')]);

CreateRoute('POST', '/account/uploads/{id}/delete', function ($request): void {
    if (!VerifyCsrf((string) $request->input('_csrf', ''))) {
        ShowAlert('Token keamanan CSRF tidak valid.', 'error');
        Redirect('/account');
        return;
    }

    $user = AuthUser();
    $id = (int) ($request->param('id') ?? 0);
    $row = DatabaseGet(
        'SELECT id, filename FROM uploads WHERE id = :id AND user_id = :uid LIMIT 1',
        [':id' => $id, ':uid' => $user['id']]
    );

    if ($row === null) {
        ShowAlert('File tidak ditemukan.', 'warning');
        Redirect('/account');
        return;
    }

    UploadDelete((string) $row['filename']);
    DatabaseDelete('uploads', ['id' => $id, 'user_id' => $user['id']]);
    ShowAlert('File berhasil dihapus.', 'success');
    Redirect('/account');
}, [AuthRequireMiddleware('/login')]);

CreateRoute('GET', '/about', function (): void {
    ShowPage('about', [
        'title' => 'Tentang — DENOVA',
        'modules' => GetModules(),
        'version' => \Denova\Core\Application::VERSION,
    ]);
});

CreateRoute('GET', '/api/status', function (): void {
    $totalRow = DatabaseGet('SELECT COUNT(*) AS total FROM notes');
    JsonResponse([
        'name' => DenovaConfig('app.name'),
        'framework' => 'DENOVA',
        'version' => \Denova\Core\Application::VERSION,
        'status' => 'ok',
        'modules' => array_keys(GetModules()),
        'notes_count' => (int) ($totalRow['total'] ?? 0),
        'authenticated' => AuthCheck(),
    ]);
});

RunWeb();
