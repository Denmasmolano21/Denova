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

    DatabaseSchemaCreate('tasks', [
        'id' => 'id',
        'title' => 'string:140',
        'status' => 'string:20|default:todo',
        'created_at' => 'datetime',
    ]);

    if (DatabaseQuery('tasks')->count() === 0) {
        DatabaseQuery('tasks')->insert([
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
            'GET /tasks?page=1&per_page=10&status=todo',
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
    $status = trim((string) $request->input('status', ''));
    $cacheKey = "tasks_page_{$page}_{$perPage}_{$status}";

    $result = CacheRemember($cacheKey, 60, static function () use ($page, $perPage, $status): array {
        $query = DatabaseQuery('tasks')
            ->select('id', 'title', 'status', 'created_at')
            ->orderBy('id', 'DESC');

        if (in_array($status, ['todo', 'doing', 'done'], true)) {
            $query->where('status', $status);
        }

        return $query->paginate($page, $perPage);
    });

    ApiPaginate($result['items'], $result['total'], $result['page'], $result['per_page']);
});

CreateRoute('GET', '/tasks/{id}', function ($request): void {
    $id = (int) ($request->param('id') ?? 0);
    if ($id <= 0) {
        ApiError('Invalid task ID.', 400);
        return;
    }

    $task = DatabaseQuery('tasks')
        ->select('id', 'title', 'status', 'created_at')
        ->where('id', $id)
        ->first();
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
    $id = DatabaseQuery('tasks')->insert([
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
    $existing = DatabaseQuery('tasks')->select('id')->where('id', $id)->first();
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

    DatabaseQuery('tasks')->where('id', $id)->update($check['data']);
    CacheClear();

    $updated = DatabaseQuery('tasks')
        ->select('id', 'title', 'status', 'created_at')
        ->where('id', $id)
        ->first();
    ApiSuccess($updated, 'Task updated.');
}, [RequireJsonMiddleware()]);

CreateRoute('DELETE', '/tasks/{id}', function ($request): void {
    $id = (int) ($request->param('id') ?? 0);
    $deleted = DatabaseQuery('tasks')->where('id', $id)->delete();
    if ($deleted === 0) {
        ApiError('Task not found.', 404);
        return;
    }

    CacheClear();
    ApiSuccess(['deleted_id' => $id], 'Task deleted.');
});

RunWeb();
