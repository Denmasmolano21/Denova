<?php

declare(strict_types=1);

return [
    'Database query builder runs parameterized fluent CRUD, filters, pagination, and guards unsafe input' => function (): void {
        DenovaReset();
        UseModule('database');

        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);
        DatabaseSchemaCreate('tasks', [
            'id' => 'id',
            'title' => 'string:140',
            'status' => 'string:20|default:todo',
            'priority' => 'integer|default:1',
            'notes' => 'text|nullable',
        ]);

        Assert::true(DatabaseSchemaHasTable('tasks'));
        Assert::false(DatabaseSchemaHasTable('missing_table'));

        $id1 = DatabaseQuery('tasks')->insert(['title' => 'Alpha', 'status' => 'todo', 'priority' => 2]);
        DatabaseQuery('tasks')->insert(['title' => 'Beta', 'status' => 'doing', 'priority' => 3, 'notes' => 'urgent']);
        DatabaseQuery('tasks')->insert(['title' => 'Gamma', 'status' => 'done', 'priority' => 1]);
        Assert::same('1', $id1);

        $compiled = DatabaseQuery('tasks')
            ->select('id', 'title', 'status')
            ->where('status', 'doing')
            ->orderBy('priority', 'DESC')
            ->limit(5)
            ->toSql();
        Assert::same('SELECT id, title, status FROM tasks WHERE status = :qb_1 ORDER BY priority DESC LIMIT 5', $compiled['sql']);
        Assert::same([':qb_1' => 'doing'], $compiled['params']);

        $doing = DatabaseQuery('tasks')->where('status', 'doing')->first();
        Assert::same('Beta', $doing['title'] ?? null);

        $high = DatabaseQuery('tasks')->where('priority', '>=', 2)->orderBy('priority', 'DESC')->get();
        Assert::same(2, count($high));
        Assert::same('Beta', $high[0]['title']);

        $inRows = DatabaseQuery('tasks')->whereIn('status', ['todo', 'done'])->orderBy('id', 'ASC')->get();
        Assert::same(2, count($inRows));
        Assert::same(0, count(DatabaseQuery('tasks')->whereIn('status', [])->get()));

        Assert::same(2, DatabaseQuery('tasks')->whereNull('notes')->count());
        Assert::true(DatabaseQuery('tasks')->whereNotNull('notes')->exists());

        $orRows = DatabaseQuery('tasks')->where('status', 'todo')->orWhere('status', 'done')->get();
        Assert::same(2, count($orRows));

        $page = DatabaseQuery('tasks')->orderBy('id', 'ASC')->paginate(1, 2);
        Assert::same(3, $page['total']);
        Assert::same(2, count($page['items']));
        Assert::same(2, $page['total_pages']);

        // Safe SQL injection guards
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseQuery('tasks; DROP TABLE tasks'));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseQuery('tasks')->where('status', 'INVALID', 'x'));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseQuery('tasks')->orderBy('id', 'SIDEWAYS'));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseQuery('tasks')->update(['status' => 'done']));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseQuery('tasks')->delete());

        // Safe update and delete with WHERE
        $updated = DatabaseQuery('tasks')->where('title', "Alpha")->update(['status' => 'done']);
        Assert::same(1, $updated);
        Assert::same('done', DatabaseQuery('tasks')->where('id', 1)->first()['status'] ?? null);

        $deleted = DatabaseQuery('tasks')->where('id', 3)->delete();
        Assert::same(1, $deleted);
        Assert::same(2, DatabaseQuery('tasks')->count());

        DatabaseSchemaDrop('tasks');
        Assert::false(DatabaseSchemaHasTable('tasks'));
    },

    'Database migrator tracks batches, skips applied migrations, reports status, and rolls back' => function (): void {
        DenovaReset();
        UseModule('database');

        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);

        $migrations = [
            '001_create_authors' => [
                'up' => static function (): void {
                    DatabaseSchemaCreate('authors', [
                        'id' => 'id',
                        'name' => 'string:100',
                        'active' => 'boolean|default:true',
                    ]);
                },
                'down' => static fn () => DatabaseSchemaDrop('authors'),
            ],
            '002_create_books' => [
                'up' => static function (): void {
                    DatabaseSchemaCreate('books', [
                        'id' => 'id',
                        'title' => 'string:150|unique',
                        'meta' => 'json|nullable',
                    ]);
                },
                'down' => static fn () => DatabaseSchemaDrop('books'),
            ],
        ];

        $firstRun = DatabaseMigrate($migrations);
        Assert::same(1, $firstRun['batch']);
        Assert::same(['001_create_authors', '002_create_books'], $firstRun['applied']);
        Assert::true(DatabaseSchemaHasTable('authors'));
        Assert::true(DatabaseSchemaHasTable('books'));

        // Re-running is idempotent
        $secondRun = DatabaseMigrate($migrations);
        Assert::same([], $secondRun['applied']);

        // Add a second batch migration
        $migrations['003_create_tags'] = [
            'up' => static function (): void {
                DatabaseSchemaCreate('tags', [
                    'id' => 'id',
                    'label' => 'string:60|unique',
                ]);
            },
            'down' => static fn () => DatabaseSchemaDrop('tags'),
        ];

        $statusBefore = DatabaseMigrationStatus($migrations);
        Assert::same('ran', $statusBefore[0]['status']);
        Assert::same('pending', $statusBefore[2]['status']);

        $thirdRun = DatabaseMigrate($migrations);
        Assert::same(2, $thirdRun['batch']);
        Assert::same(['003_create_tags'], $thirdRun['applied']);
        Assert::true(DatabaseSchemaHasTable('tags'));

        $rollback = DatabaseMigrateRollback($migrations, 1);
        Assert::same(['003_create_tags'], $rollback['rolled_back']);
        Assert::false(DatabaseSchemaHasTable('tags'));
        Assert::true(DatabaseSchemaHasTable('authors'));
    },

    'ModuleManager supports denova-module.json manifests, custom entry, requires, version checks, and traversal blocking' => function (): void {
        $tmpDir = sys_get_temp_dir() . '/denova_ext_test_' . bin2hex(random_bytes(4));
        mkdir($tmpDir . '/base_ext', 0755, true);
        mkdir($tmpDir . '/custom_ext/src', 0755, true);
        mkdir($tmpDir . '/bad_path_ext', 0755, true);
        mkdir($tmpDir . '/bad_ver_ext', 0755, true);

        try {
            // Dependency extension
            file_put_contents($tmpDir . '/base_ext/denova-module.json', json_encode([
                'name' => 'base_ext',
                'version' => '1.0.0',
                'description' => 'Base helper extension',
                'denova' => '>=0.2.0',
            ]));
            file_put_contents($tmpDir . '/base_ext/module.php', "<?php\n\$GLOBALS['__denova_ext_order'][] = 'base_ext';\n");

            // Extension with custom entry + requires
            file_put_contents($tmpDir . '/custom_ext/denova-module.json', json_encode([
                'name' => 'custom_ext',
                'version' => '1.2.0',
                'description' => 'Extension with custom entry',
                'denova' => '^' . \Denova\Core\Application::VERSION,
                'entry' => 'src/bootstrap.php',
                'requires' => ['base_ext'],
            ]));
            file_put_contents($tmpDir . '/custom_ext/src/bootstrap.php', "<?php\n\$GLOBALS['__denova_ext_order'][] = 'custom_ext';\n");

            // Traversal attempt manifest
            file_put_contents($tmpDir . '/bad_path_ext/denova-module.json', json_encode([
                'name' => 'bad_path_ext',
                'entry' => '../escape.php',
            ]));

            // Incompatible version constraint manifest
            file_put_contents($tmpDir . '/bad_ver_ext/denova-module.json', json_encode([
                'name' => 'bad_ver_ext',
                'denova' => '>=99.0.0',
            ]));
            file_put_contents($tmpDir . '/bad_ver_ext/module.php', "<?php\n");

            $GLOBALS['__denova_ext_order'] = [];
            $app = DenovaReset(['modules' => ['paths' => [$tmpDir]]]);

            $info = $app->modules->info('custom_ext');
            Assert::true($info !== null);
            Assert::same('denova-module.json', $info['metadata']['manifest']);
            Assert::same('1.2.0', $info['metadata']['version']);

            $loaded = UseModule('custom_ext');
            Assert::true($loaded['loaded']);
            Assert::true(HasModule('base_ext'));
            Assert::same(['base_ext', 'custom_ext'], $GLOBALS['__denova_ext_order']);

            Assert::throws(RuntimeException::class, static fn () => UseModule('bad_path_ext'));
            Assert::throws(RuntimeException::class, static fn () => UseModule('bad_ver_ext'));
        } finally {
            unset($GLOBALS['__denova_ext_order']);
            $it = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($tmpDir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $file) {
                $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
            }
            rmdir($tmpDir);
        }
    },
];
