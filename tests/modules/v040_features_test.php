<?php

declare(strict_types=1);

use Denova\Core\Application;
use Denova\Core\Env;
use Denova\Core\Request;
use Denova\Core\Response;
use Denova\Core\Router;

if (!class_exists('DenovaV040TestController')) {
    class DenovaV040TestController
    {
        public function index(Request $request): Response
        {
            return Response::json(['ok' => true, 'action' => 'index', 'q' => $request->input('q')]);
        }

        public function show(Request $request): Response
        {
            return Response::json(['ok' => true, 'id' => $request->param('id')]);
        }

        public static function health(Request $request): Response
        {
            return Response::json(['ok' => true, 'static' => true]);
        }

        private function secret(Request $request): Response
        {
            return Response::text('nope');
        }
    }
}

return [
    'Env loader parses quotes, comments, export, casts literals, and preserves existing vars' => function (): void {
        Env::clear();
        $tmpFile = sys_get_temp_dir() . '/denova_env_' . bin2hex(random_bytes(4)) . '.env';
        $content = <<<'ENV'
        # Comment line
        APP_NAME="DENOVA Blog"
        export APP_ENV=production
        APP_DEBUG=false
        EMPTY_VAL=empty
        NULL_VAL=null
        QUOTED_SINGLE='hello # not comment'
        INLINE_COMMENT=sqlite # inline note
        ESCAPED_QUOTE="say \"hi\""
        ENV;
        file_put_contents($tmpFile, $content);

        try {
            $parsed = LoadEnv($tmpFile);
            Assert::same('DENOVA Blog', Env('APP_NAME'));
            Assert::same('production', Env('APP_ENV'));
            Assert::false(Env('APP_DEBUG'));
            Assert::same('', Env('EMPTY_VAL'));
            Assert::same(null, Env('NULL_VAL'));
            Assert::same('hello # not comment', Env('QUOTED_SINGLE'));
            Assert::same('sqlite', Env('INLINE_COMMENT'));
            Assert::same('say "hi"', Env('ESCAPED_QUOTE'));
            Assert::same('fallback', Env('DOES_NOT_EXIST', 'fallback'));
            Assert::true(array_key_exists('APP_NAME', $parsed));

            // Should not override existing values when $override = false
            $tmpOverride = sys_get_temp_dir() . '/denova_env_ov_' . bin2hex(random_bytes(4)) . '.env';
            file_put_contents($tmpOverride, "APP_ENV=staging\n");
            LoadEnv($tmpOverride, false);
            Assert::same('production', Env('APP_ENV'));
            LoadEnv($tmpOverride, true);
            Assert::same('staging', Env('APP_ENV'));
            @unlink($tmpOverride);
        } finally {
            @unlink($tmpFile);
            Env::clear();
        }
    },

    'Application auto-loads .env from app root into default config' => function (): void {
        Env::clear();
        $tmpDir = sys_get_temp_dir() . '/denova_app_env_' . bin2hex(random_bytes(4));
        mkdir($tmpDir, 0755, true);
        file_put_contents($tmpDir . '/.env', "APP_NAME=\"Auto Env App\"\nAPP_ENV=production\nAPP_DEBUG=false\n");

        try {
            $app = new Application([], $tmpDir);
            Assert::same('Auto Env App', $app->config->get('app.name'));
            Assert::same('production', $app->config->get('app.env'));
            Assert::false((bool) $app->config->get('app.debug'));
        } finally {
            @unlink($tmpDir . '/.env');
            @rmdir($tmpDir);
            Env::clear();
        }
    },

    'Router supports CreateGroup prefixes, nested groups, middlewares, and controller binding' => function (): void {
        $app = DenovaReset();
        $order = [];

        $outerMw = static function (Request $req, callable $next) use (&$order): Response {
            $order[] = 'outer';
            $res = $next($req);
            $res->header('X-Outer', '1');
            return $res;
        };
        $innerMw = static function (Request $req, callable $next) use (&$order): Response {
            $order[] = 'inner';
            return $next($req);
        };

        CreateGroup('/api', [$outerMw], function () use ($innerMw): void {
            CreateRoute('GET', '/health', [DenovaV040TestController::class, 'health']);
            CreateGroup('/v1', [$innerMw], function (): void {
                CreateRoute('GET', '/items', [DenovaV040TestController::class, 'index']);
                CreateRoute('GET', '/items/{id}', [DenovaV040TestController::class, 'show']);
            });
        });

        // Root route registered after groups must NOT inherit prefix/middleware
        CreateRoute('GET', '/plain', static fn () => Response::text('ok'));

        $resItem = $app->handle(new Request('GET', '/api/v1/items/42'));
        Assert::same(200, $resItem->status());
        Assert::same('1', $resItem->getHeader('X-Outer'));
        Assert::same(['outer', 'inner'], $order);
        Assert::contains('"id":"42"', $resItem->body());

        $resHealth = $app->handle(new Request('GET', '/api/health'));
        Assert::same(200, $resHealth->status());
        Assert::contains('"static":true', $resHealth->body());

        $resPlain = $app->handle(new Request('GET', '/plain'));
        Assert::same(200, $resPlain->status());
        Assert::same(null, $resPlain->getHeader('X-Outer'));

        Assert::throws(
            InvalidArgumentException::class,
            static fn () => $app->router->add('GET', '/bad-class', ['NoSuchControllerClass', 'index'])
        );
        Assert::throws(
            InvalidArgumentException::class,
            static fn () => $app->router->add('GET', '/bad-method', [DenovaV040TestController::class, 'secret'])
        );

        // Exception inside group callback must still pop group stack
        $router = new Router();
        Assert::throws(RuntimeException::class, static function () use ($router): void {
            $router->group('/oops', static function (): void {
                throw new RuntimeException('boom');
            });
        });
        $router->add('GET', '/clean', static fn () => Response::text('clean'));
        Assert::same('found', $router->match('GET', '/clean')['status']);
        Assert::same('not_found', $router->match('GET', '/oops/clean')['status']);
    },

    'QueryBuilder supports join, leftJoin, groupBy, having, and guards unsafe expressions' => function (): void {
        UseModule('database');
        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);

        DatabaseSchemaCreate('qb_authors', [
            'id' => 'id',
            'name' => 'string:100',
        ]);
        DatabaseSchemaCreate('qb_posts', [
            'id' => 'id',
            'author_id' => 'integer',
            'title' => 'string:150',
            'published' => 'boolean|default:true',
        ]);

        $aliceId = (int) DatabaseQuery('qb_authors')->insert(['name' => 'Alice']);
        $bobId = (int) DatabaseQuery('qb_authors')->insert(['name' => 'Bob']);
        $carolId = (int) DatabaseQuery('qb_authors')->insert(['name' => 'Carol']);

        DatabaseQuery('qb_posts')->insert(['author_id' => $aliceId, 'title' => 'First Post', 'published' => 1]);
        DatabaseQuery('qb_posts')->insert(['author_id' => $aliceId, 'title' => 'Second Post', 'published' => 1]);
        DatabaseQuery('qb_posts')->insert(['author_id' => $bobId, 'title' => 'Draft Post', 'published' => 0]);

        // LEFT JOIN with alias
        $publishedPosts = DatabaseQuery('qb_posts')
            ->select('qb_posts.title', 'qb_authors.name AS author_name')
            ->leftJoin('qb_authors', 'qb_posts.author_id', '=', 'qb_authors.id')
            ->where('qb_posts.published', 1)
            ->orderBy('qb_posts.id', 'ASC')
            ->get();

        Assert::same(2, count($publishedPosts));
        Assert::same('Alice', $publishedPosts[0]['author_name']);
        Assert::same('First Post', $publishedPosts[0]['title']);

        // INNER JOIN count
        $innerCount = DatabaseQuery('qb_posts')
            ->join('qb_authors', 'qb_posts.author_id', '=', 'qb_authors.id')
            ->where('qb_authors.id', $aliceId)
            ->count();
        Assert::same(2, $innerCount);

        // GROUP BY + HAVING + paginate accuracy
        $activeAuthors = DatabaseQuery('qb_authors')
            ->select('qb_authors.id', 'qb_authors.name', 'COUNT(qb_posts.id) AS post_count')
            ->leftJoin('qb_posts', 'qb_posts.author_id', '=', 'qb_authors.id')
            ->groupBy('qb_authors.id', 'qb_authors.name')
            ->having('COUNT(qb_posts.id)', '>=', 2)
            ->get();

        Assert::same(1, count($activeAuthors));
        Assert::same('Alice', $activeAuthors[0]['name']);
        Assert::same(2, (int) $activeAuthors[0]['post_count']);

        // All authors count (Carol has 0 posts)
        $allGrouped = DatabaseQuery('qb_authors')
            ->select('qb_authors.id', 'COUNT(qb_posts.id) AS post_count')
            ->leftJoin('qb_posts', 'qb_posts.author_id', '=', 'qb_authors.id')
            ->groupBy('qb_authors.id')
            ->paginate(1, 2);

        Assert::same(3, $allGrouped['total']);
        Assert::same(2, count($allGrouped['items']));
        Assert::same(2, $allGrouped['total_pages']);

        // Security guards
        Assert::throws(
            InvalidArgumentException::class,
            static fn () => DatabaseQuery('qb_posts')->join('qb_authors', 'a', '=', 'b', 'EVIL')
        );
        Assert::throws(
            InvalidArgumentException::class,
            static fn () => DatabaseQuery('qb_posts')->join('qb_authors; DROP TABLE qb_posts', 'qb_posts.id', '=', 'qb_authors.id')
        );
        Assert::throws(
            InvalidArgumentException::class,
            static fn () => DatabaseQuery('qb_posts')->select('1; DROP TABLE qb_posts')
        );
        Assert::throws(
            InvalidArgumentException::class,
            static fn () => DatabaseQuery('qb_posts')->having('COUNT(1); DROP TABLE qb_posts', '>', 0)
        );
        Assert::true($carolId > 0);
    },

    'Blog showcase migration, PostController, and slugger extension work together' => function (): void {
        $app = DenovaReset([], dirname(__DIR__, 2) . '/examples/blog');
        $app->modules->addSearchPath(dirname(__DIR__, 2) . '/examples/blog/modules');
        UseModule('database');
        UseModule('authentication');
        UseModule('api');
        UseModule('slugger');

        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);
        AuthEnsureTable();
        DatabaseMigrate(dirname(__DIR__, 2) . '/examples/blog/migrations');
        Assert::true(DatabaseSchemaHasTable('posts'));

        $author = AuthRegister('writer@example.com', 'Password123!', 'Denova Writer');
        Assert::true($author['ok']);
        $slug = SluggerMake('Hello DENOVA v0.4.0!');
        Assert::same('hello-denova-v040', $slug);

        DatabaseQuery('posts')->insert([
            'author_id' => (int) $author['user']['id'],
            'slug' => $slug,
            'title' => 'Hello DENOVA v0.4.0!',
            'body' => 'Testing real-world blog showcase with joins and route groups.',
            'published' => 1,
            'created_at' => gmdate('Y-m-d\TH:i:s\Z'),
        ]);

        require_once dirname(__DIR__, 2) . '/examples/blog/controllers/PostController.php';
        CreateGroup('/api', [ApiCorsMiddleware()], function (): void {
            CreateRoute('GET', '/posts', [PostController::class, 'index']);
            CreateRoute('GET', '/posts/{slug}', [PostController::class, 'show']);
            CreateRoute('GET', '/authors', [PostController::class, 'authors']);
        });

        $listRes = $app->handle(new Request('GET', '/api/posts'));
        Assert::same(200, $listRes->status());
        Assert::contains('Denova Writer', $listRes->body());
        Assert::contains('hello-denova-v040', $listRes->body());

        $showRes = $app->handle(new Request('GET', '/api/posts/hello-denova-v040'));
        Assert::same(200, $showRes->status());
        Assert::contains('Hello DENOVA v0.4.0!', $showRes->body());

        $authorsRes = $app->handle(new Request('GET', '/api/authors'));
        Assert::same(200, $authorsRes->status());
        Assert::contains('"post_count":1', $authorsRes->body());
    },
];
