<?php

declare(strict_types=1);

/**
 * DENOVA REST API Example
 * Demonstrates a pure JSON REST API combining `api`, `database`, `cache`, `validation`, and `middleware`.
 *
 * Run:
 *   cd examples/rest-api
 *   php ../../cli/denova serve 127.0.0.1:8081
 */

require_once dirname(__DIR__, 2) . '/denova.php';

DenovaConfig([
    'app' => [
        'name' => 'DENOVA REST API Demo',
        'env' => 'development',
        'debug' => true,
        'base_path' => __DIR__,
        'log_file' => __DIR__ . '/storage/api.log',
    ],
]);

UseModule('database');
UseModule('validation');
UseModule('cache');
UseModule('api');
UseModule('middleware');

CacheConfigure([
    'driver' => 'file',
    'directory' => __DIR__ . '/storage/cache',
    'default_ttl' => 60,
]);

UseMiddleware(SecurityHeadersMiddleware());
UseMiddleware(RequestLoggerMiddleware());
UseMiddleware(ApiCorsMiddleware(['*']));
UseMiddleware(ApiRateLimitMiddleware(120, 60));

OnWebStart(function (): void {
    DatabaseConnect([
        'driver' => 'sqlite',
        'database' => __DIR__ . '/storage/tasks.sqlite',
    ]);

    DatabaseExecute(
        'CREATE TABLE IF NOT EXISTS tasks (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            title TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT "todo",
            created_at TEXT NOT NULL
        )'
    );

    $count = DatabaseGet('SELECT COUNT(*) AS total FROM tasks');
    if ((int) ($count['total'] ?? 0) === 0) {
        DatabaseInsert('tasks', [
            'title' => 'Pelajari dokumentasi DENOVA',
            'status' => 'todo',
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);
    }
});

OnRouteNotFound(function ($request): void {
    ApiError("Endpoint '{$request->path}' not found.", 404);
});

CreateRoute('GET', '/', function (): void {
    ApiSuccess([
        'service' => DenovaConfig('app.name'),
        'framework' => 'DENOVA',
        'version' => \Denova\Core\Application::VERSION,
        'endpoints' => [
            'GET /tasks?page=1&per_page=10',
            'GET /tasks/{id}',
            'POST /tasks',
            'PATCH /tasks/{id}',
            'DELETE /tasks/{id}',
        ],
    ]);
});

CreateRoute('GET', '/tasks', function ($request): void {
    $page = max(1, (int) $request->input('page', 1));
    $perPage = min(50, max(1, (int) $request->input('per_page', 10)));
    $offset = ($page - 1) * $perPage;
    $cacheKey = "tasks_page_{$page}_{$perPage}";

    $result = CacheRemember($cacheKey, 60, static function () use ($perPage, $offset): array {
        $totalRow = DatabaseGet('SELECT COUNT(*) AS total FROM tasks');
        $items = DatabaseGetAll(
            'SELECT id, title, status, created_at FROM tasks ORDER BY id DESC LIMIT :limit OFFSET :offset',
            [':limit' => $perPage, ':offset' => $offset]
        );
        return ['total' => (int) ($totalRow['total'] ?? 0), 'items' => $items];
    });

    ApiPaginate($result['items'], $result['total'], $page, $perPage);
});

CreateRoute('GET', '/tasks/{id}', function ($request): void {
    $id = (int) ($request->param('id') ?? 0);
    if ($id <= 0) {
        ApiError('Invalid task ID.', 400);
        return;
    }

    $task = DatabaseGet('SELECT id, title, status, created_at FROM tasks WHERE id = :id LIMIT 1', [':id' => $id]);
    if ($task === null) {
        ApiError('Task not found.', 404);
        return;
    }

    ApiSuccess($task);
});

CreateRoute('POST', '/tasks', function ($request): void {
    $check = Validate($request->all(), [
        'title' => 'required|string|min:3|max:140',
        'status' => 'in:todo,doing,done',
    ]);

    if (!$check['valid']) {
        ApiError('Validation failed.', 422, $check['errors']);
        return;
    }

    $status = (string) ($check['data']['status'] ?? 'todo');
    $createdAt = gmdate('Y-m-d\TH:i:s\Z');
    $id = DatabaseInsert('tasks', [
        'title' => $check['data']['title'],
        'status' => $status,
        'created_at' => $createdAt,
    ]);

    CacheClear();
    ApiSuccess([
        'id' => (int) $id,
        'title' => $check['data']['title'],
        'status' => $status,
        'created_at' => $createdAt,
    ], 'Task created.', 201);
}, [RequireJsonMiddleware()]);

CreateRoute('PATCH', '/tasks/{id}', function ($request): void {
    $id = (int) ($request->param('id') ?? 0);
    $existing = DatabaseGet('SELECT id FROM tasks WHERE id = :id LIMIT 1', [':id' => $id]);
    if ($existing === null) {
        ApiError('Task not found.', 404);
        return;
    }

    $check = Validate($request->all(), [
        'title' => 'string|min:3|max:140',
        'status' => 'in:todo,doing,done',
    ]);

    if (!$check['valid']) {
        ApiError('Validation failed.', 422, $check['errors']);
        return;
    }

    if ($check['data'] === []) {
        ApiError('Provide at least one field to update (title or status).', 400);
        return;
    }

    DatabaseUpdate('tasks', $check['data'], ['id' => $id]);
    CacheClear();

    $updated = DatabaseGet('SELECT id, title, status, created_at FROM tasks WHERE id = :id LIMIT 1', [':id' => $id]);
    ApiSuccess($updated, 'Task updated.');
}, [RequireJsonMiddleware()]);

CreateRoute('DELETE', '/tasks/{id}', function ($request): void {
    $id = (int) ($request->param('id') ?? 0);
    $deleted = DatabaseDelete('tasks', ['id' => $id]);
    if ($deleted === 0) {
        ApiError('Task not found.', 404);
        return;
    }

    CacheClear();
    ApiSuccess(['deleted_id' => $id], 'Task deleted.');
});

RunWeb();
