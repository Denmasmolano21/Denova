<?php

declare(strict_types=1);

return [
    'Validation module accepts valid data and rejects invalid input' => function (): void {
        DenovaReset();
        UseModule('validation');

        $ok = Validate([
            'name' => '  Denova Dev  ',
            'email' => 'dev@example.com',
            'age' => '21',
            'role' => 'admin',
        ], [
            'name' => 'required|string|min:3|max:50',
            'email' => 'required|email',
            'age' => 'required|integer|min:18',
            'role' => 'required|in:admin,user',
        ]);
        Assert::true($ok['valid']);
        Assert::same('Denova Dev', $ok['data']['name']);
        Assert::same(21, $ok['data']['age']);

        $bad = Validate(['email' => 'not-an-email', 'title' => ''], [
            'title' => 'required|min:3',
            'email' => 'required|email',
        ]);
        Assert::false($bad['valid']);
        Assert::true(isset($bad['errors']['title']));
        Assert::true(isset($bad['errors']['email']));
    },

    'Database module performs parameterized SQLite CRUD and rolls back failed transactions' => function (): void {
        DenovaReset();
        UseModule('database');

        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);
        DatabaseExecute('CREATE TABLE items (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL)');

        $id = DatabaseInsert('items', ['name' => "O'Reilly; DROP TABLE items;--"]);
        Assert::same('1', $id);

        $row = DatabaseGet('SELECT * FROM items WHERE id = :id', [':id' => 1]);
        Assert::same("O'Reilly; DROP TABLE items;--", $row['name'] ?? null);

        $updated = DatabaseUpdate('items', ['name' => 'Updated'], ['id' => 1]);
        Assert::same(1, $updated);

        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseUpdate('items', ['name' => 'x'], []));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseDelete('items', []));
        Assert::throws(InvalidArgumentException::class, static fn () => DatabaseInsert('items;DROP', ['name' => 'x']));

        // Transaction rollback test
        Assert::throws(RuntimeException::class, static function (): void {
            DatabaseTransaction(static function (): void {
                DatabaseInsert('items', ['name' => 'WillRollback']);
                throw new RuntimeException('boom');
            });
        });

        $all = DatabaseGetAll('SELECT * FROM items');
        Assert::same(1, count($all));
        Assert::same('Updated', $all[0]['name']);

        $deleted = DatabaseDelete('items', ['id' => 1]);
        Assert::same(1, $deleted);
        Assert::same(null, DatabaseGet('SELECT * FROM items WHERE id = :id', [':id' => 1]));
    },

    'UI module escapes alerts and HTML attributes against XSS' => function (): void {
        DenovaReset();
        UseModule('ui');

        ShowAlert('<script>alert(1)</script>', 'success');
        Assert::true(HasAlerts());
        $html = RenderAlerts();
        Assert::notContains('<script>', $html);
        Assert::contains('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        Assert::contains('denova-alert-success', $html);
        Assert::false(HasAlerts());

        $attrs = HtmlAttrs(['id' => 'btn', 'data-x' => 'a"b', 'disabled' => true, 'hidden' => false]);
        Assert::same('id="btn" data-x="a&quot;b" disabled', $attrs);
    },
];
