<?php

declare(strict_types=1);

return [
    'CLI migration commands create, run, inspect status, and roll back SQLite migrations' => function (): void {
        $cli = escapeshellarg(dirname(__DIR__, 2) . '/cli/denova');
        $php = escapeshellarg(PHP_BINARY);
        $tmpDir = sys_get_temp_dir() . '/denova_cli_mig_' . bin2hex(random_bytes(4));
        $migDir = $tmpDir . '/migrations';
        $dbPath = $tmpDir . '/app.sqlite';
        mkdir($tmpDir, 0755, true);

        try {
            $cmdMake = "{$php} {$cli} make:migration create_posts_table --dir=" . escapeshellarg($migDir);
            exec($cmdMake, $outMake, $codeMake);
            Assert::same(0, $codeMake);
            $files = glob($migDir . '/*.php') ?: [];
            Assert::same(1, count($files));

            $cmdMigrate = "{$php} {$cli} migrate --db=" . escapeshellarg($dbPath) . ' --dir=' . escapeshellarg($migDir);
            exec($cmdMigrate, $outMig, $codeMig);
            Assert::same(0, $codeMig);
            Assert::contains('[RAN]', implode("\n", $outMig));

            $cmdStatus = "{$php} {$cli} migrate:status --db=" . escapeshellarg($dbPath) . ' --dir=' . escapeshellarg($migDir);
            exec($cmdStatus, $outStatus, $codeStatus);
            Assert::same(0, $codeStatus);
            Assert::contains('ran', implode("\n", $outStatus));

            // Idempotent re-run
            $outMig2 = [];
            exec($cmdMigrate, $outMig2, $codeMig2);
            Assert::same(0, $codeMig2);
            Assert::contains('Tidak ada migrasi pending.', implode("\n", $outMig2));

            $cmdRollback = "{$php} {$cli} migrate:rollback --steps=1 --db=" . escapeshellarg($dbPath) . ' --dir=' . escapeshellarg($migDir);
            exec($cmdRollback, $outRoll, $codeRoll);
            Assert::same(0, $codeRoll);
            Assert::contains('[REVERTED]', implode("\n", $outRoll));
        } finally {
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

    'Extension demo slugger loads via denova-module.json custom entry' => function (): void {
        $extPath = dirname(__DIR__, 2) . '/examples/extension-demo/modules';
        $app = DenovaReset(['modules' => ['paths' => [$extPath]]]);

        $info = $app->modules->info('slugger');
        Assert::true($info !== null);
        Assert::same('denova-module.json', $info['metadata']['manifest']);

        UseModule('slugger');
        Assert::true(HasModule('slugger'));
        Assert::same('halo-dunia-denova', SluggerMake('Halo Dunia, DENOVA!'));
    },
];
