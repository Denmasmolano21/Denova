<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Escape($title ?? 'DENOVA Mini Blog') ?></title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; margin: 0; background: #0f172a; color: #e2e8f0; line-height: 1.6; }
        header { background: #1e293b; border-bottom: 1px solid #334155; padding: 1rem 1.5rem; }
        nav { max-width: 820px; margin: 0 auto; display: flex; justify-content: space-between; align-items: center; gap: 1rem; flex-wrap: wrap; }
        nav a { color: #5eead4; text-decoration: none; font-weight: 600; }
        .links { display: flex; gap: 1rem; align-items: center; }
        main { max-width: 820px; margin: 2rem auto; padding: 0 1.25rem; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 1.5rem; margin-bottom: 1rem; }
        .muted { color: #94a3b8; font-size: .9rem; }
        .btn { display: inline-block; background: #0f766e; color: #fff; border: none; border-radius: 8px; padding: .55rem 1rem; cursor: pointer; font-weight: 600; text-decoration: none; }
        .btn-outline { background: transparent; border: 1px solid #475569; color: #e2e8f0; }
        .form-group { margin-bottom: 1rem; }
        label { display: block; margin-bottom: .3rem; font-weight: 600; font-size: .9rem; }
        input, textarea { width: 100%; box-sizing: border-box; padding: .6rem .75rem; border-radius: 8px; border: 1px solid #475569; background: #0f172a; color: #f8fafc; font-family: inherit; }
        .denova-alert { padding: .75rem 1rem; border-radius: 8px; margin-bottom: 1rem; }
        .denova-alert-success { background: #064e3b; color: #a7f3d0; }
        .denova-alert-error { background: #7f1d1d; color: #fecaca; }
        .denova-alert-info { background: #0c4a6e; color: #bae6fd; }
    </style>
</head>
<body>
    <header>
        <nav>
            <a href="/"><?= Escape(DenovaConfig('app.name')) ?></a>
            <div class="links">
                <a href="/api/posts">API</a>
                <?php if (function_exists('AuthCheck') && AuthCheck()): ?>
                    <a href="/write">Tulis Artikel</a>
                    <form method="post" action="/logout" style="margin:0;">
                        <?= CsrfField() ?>
                        <button type="submit" class="btn btn-outline">Keluar</button>
                    </form>
                <?php else: ?>
                    <a href="/login">Masuk</a>
                    <a href="/register">Daftar</a>
                <?php endif; ?>
            </div>
        </nav>
    </header>
    <main>
        <?= function_exists('RenderAlerts') ? RenderAlerts() : '' ?>
        <?= $content ?? '' ?>
    </main>
</body>
</html>
