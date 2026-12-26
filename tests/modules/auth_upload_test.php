<?php

declare(strict_types=1);

use Denova\Core\Request;
use Denova\Core\Response;

return [
    'Authentication module registers, hashes, logs in, protects routes, and logs out' => function (): void {
        DenovaReset();
        UseModule('database');
        UseModule('session');
        UseModule('authentication');
        AuthReset();

        DatabaseConnect(['driver' => 'sqlite', 'database' => ':memory:']);
        AuthEnsureTable();

        // Rejects invalid email and weak password
        $badEmail = AuthRegister('not-an-email', 'StrongPass123!', 'Bad');
        Assert::false($badEmail['ok']);

        $weakPass = AuthRegister('user@example.com', '123', 'Weak');
        Assert::false($weakPass['ok']);

        // Registers cleanly and never exposes password_hash
        $reg = AuthRegister('  User@Example.com ', 'StrongPass123!', 'Budi', ['password_hash' => 'injected']);
        Assert::true($reg['ok']);
        Assert::same('user@example.com', $reg['user']['email'] ?? null);
        Assert::same('Budi', $reg['user']['name'] ?? null);
        Assert::false(isset($reg['user']['password_hash']));

        // Raw row in DB must store a password_hash(), never plaintext or injected value
        $raw = DatabaseGet('SELECT password_hash FROM users WHERE email = :email', [':email' => 'user@example.com']);
        Assert::true(is_string($raw['password_hash'] ?? null));
        Assert::false(($raw['password_hash'] ?? '') === 'StrongPass123!');
        Assert::false(($raw['password_hash'] ?? '') === 'injected');
        Assert::true(AuthVerifyPassword('StrongPass123!', (string) $raw['password_hash']));

        // Duplicate email blocked
        $dup = AuthRegister('user@example.com', 'AnotherPass123!', 'Budi 2');
        Assert::false($dup['ok']);

        // Unauthenticated middleware returns 302 for HTML and 401 for JSON
        $app = DenovaApp();
        $app->router->add('GET', '/secret', static fn (): Response => Response::text('top-secret'), [AuthRequireMiddleware('/login')]);

        $guestHtml = $app->handle(new Request('GET', '/secret'));
        Assert::same(302, $guestHtml->status());
        Assert::same('/login', $guestHtml->getHeader('Location'));
        Assert::true(HasAlerts());
        GetAlerts(); // clear

        $guestJson = $app->handle(new Request('GET', '/secret', [], [], ['Accept' => 'application/json']));
        Assert::same(401, $guestJson->status());
        Assert::contains('"error":true', $guestJson->body());

        // Wrong password fails
        Assert::false(AuthAttempt('user@example.com', 'WrongPass'));
        Assert::false(AuthCheck());

        // Correct password succeeds and passes protected route
        Assert::true(AuthAttempt('USER@example.com', 'StrongPass123!'));
        Assert::true(AuthCheck());
        $current = AuthUser();
        Assert::same('user@example.com', $current['email'] ?? null);
        Assert::false(isset($current['password_hash']));

        $authed = $app->handle(new Request('GET', '/secret'));
        Assert::same(200, $authed->status());
        Assert::same('top-secret', $authed->body());

        // Logout clears state
        AuthLogout();
        Assert::false(AuthCheck());
        Assert::same(null, AuthUser());
    },

    'Upload module enforces extension allowlist, real MIME check, size limits, and safe deletion' => function (): void {
        DenovaReset();
        UseModule('upload');

        $tmpBase = sys_get_temp_dir() . '/denova_upload_test_' . bin2hex(random_bytes(4));
        $uploadDir = $tmpBase . '/uploads';
        mkdir($tmpBase, 0755, true);

        $txtFile = $tmpBase . '/note.txt';
        $phpFile = $tmpBase . '/shell.php';
        $spoofFile = $tmpBase . '/fake.png';
        $bigFile = $tmpBase . '/big.txt';

        file_put_contents($txtFile, 'Halo dari file upload DENOVA.');
        file_put_contents($phpFile, '<?php echo "hacked"; ?>');
        file_put_contents($spoofFile, 'This is plain text pretending to be a PNG image.');
        file_put_contents($bigFile, str_repeat('A', 2048));

        try {
            $opts = [
                'directory' => $uploadDir,
                'is_uploaded_check' => false,
                'max_bytes' => 1024,
            ];

            // Rejects PHP executable file even if mistakenly added to allowed_extensions
            $badExt = UploadStore([
                'name' => 'shell.php',
                'tmp_name' => $phpFile,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($phpFile),
            ], array_merge($opts, ['allowed_extensions' => ['php', 'txt']]));
            Assert::false($badExt['ok']);

            // Rejects spoofed MIME (.png containing plain text)
            $spoof = UploadStore([
                'name' => 'fake.png',
                'tmp_name' => $spoofFile,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($spoofFile),
            ], $opts);
            Assert::false($spoof['ok']);
            Assert::contains('tidak sesuai', (string) $spoof['error']);

            // Rejects oversized file
            $big = UploadStore([
                'name' => 'big.txt',
                'tmp_name' => $bigFile,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($bigFile),
            ], $opts);
            Assert::false($big['ok']);

            // Rejects PHP upload error codes
            $err = UploadValidate([
                'name' => 'missing.txt',
                'tmp_name' => '',
                'error' => UPLOAD_ERR_NO_FILE,
                'size' => 0,
            ], $opts);
            Assert::false($err['valid']);

            // Stores valid text file with random safe filename
            $saved = UploadStore([
                'name' => '../../note.txt',
                'tmp_name' => $txtFile,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($txtFile),
            ], $opts);
            Assert::true($saved['ok']);
            Assert::same('note.txt', $saved['original_name']);
            Assert::same('txt', $saved['extension']);
            Assert::same('text/plain', $saved['mime']);
            Assert::true(str_ends_with((string) $saved['filename'], '.txt'));
            Assert::false(str_contains((string) $saved['filename'], '..'));
            Assert::true(is_file((string) $saved['path']));

            // Path traversal on delete is blocked
            Assert::throws(InvalidArgumentException::class, static fn () => UploadDelete('../note.txt', $uploadDir));

            // Safe delete removes the stored file
            Assert::true(UploadDelete((string) $saved['filename'], $uploadDir));
            Assert::false(is_file((string) $saved['path']));
        } finally {
            @unlink($txtFile);
            @unlink($phpFile);
            @unlink($spoofFile);
            @unlink($bigFile);
            @rmdir($uploadDir);
            @rmdir($tmpBase);
        }
    },
];
