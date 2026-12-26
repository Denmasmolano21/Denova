<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= Escape($title ?? DenovaConfig('app.name')) ?></title>
    <style>
        :root {
            --bg: #0b1120;
            --surface: #111827;
            --surface-2: #1f2937;
            --border: #334155;
            --text: #e2e8f0;
            --muted: #94a3b8;
            --accent: #38bdf8;
            --accent-hover: #0ea5e9;
            --danger: #ef4444;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif;
            background: radial-gradient(circle at top right, #172554 0%, var(--bg) 45%);
            color: var(--text);
            min-height: 100vh;
            line-height: 1.6;
        }
        header {
            border-bottom: 1px solid rgba(51, 65, 85, .7);
            background: rgba(11, 17, 32, .82);
            backdrop-filter: blur(8px);
            position: sticky;
            top: 0;
        }
        .nav {
            max-width: 900px;
            margin: 0 auto;
            padding: 1rem 1.25rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 1rem;
        }
        .brand {
            font-weight: 800;
            font-size: 1.15rem;
            letter-spacing: .04em;
            color: #fff;
            text-decoration: none;
        }
        .brand span { color: var(--accent); }
        nav a {
            color: var(--muted);
            text-decoration: none;
            margin-left: 1.25rem;
            font-size: .95rem;
            transition: color .15s;
        }
        nav a:hover { color: #fff; }
        main {
            max-width: 900px;
            margin: 2.5rem auto;
            padding: 0 1.25rem 4rem;
        }
        .card {
            background: rgba(17, 24, 39, .92);
            border: 1px solid var(--border);
            border-radius: 14px;
            padding: 1.75rem;
            margin-bottom: 1.5rem;
        }
        .hero h1 {
            margin: 0 0 .5rem;
            font-size: 2.2rem;
            line-height: 1.2;
        }
        .hero p { color: var(--muted); margin: 0 0 1.5rem; font-size: 1.05rem; }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 1rem;
            margin: 1.5rem 0;
        }
        .stat-card {
            background: var(--surface-2);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 1.1rem;
            text-align: center;
        }
        .stat-value { font-size: 1.9rem; font-weight: 700; color: var(--accent); }
        .stat-label { font-size: .85rem; color: var(--muted); }
        .btn {
            display: inline-block;
            background: var(--accent);
            color: #082f49;
            font-weight: 600;
            border: none;
            border-radius: 8px;
            padding: .65rem 1.2rem;
            text-decoration: none;
            cursor: pointer;
            font-size: .95rem;
        }
        .btn:hover { background: var(--accent-hover); }
        .btn-outline {
            background: transparent;
            color: var(--text);
            border: 1px solid var(--border);
            margin-left: .5rem;
        }
        .btn-danger {
            background: rgba(239, 68, 68, .15);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, .4);
            padding: .35rem .75rem;
            font-size: .85rem;
        }
        .btn-danger:hover { background: rgba(239, 68, 68, .28); }
        label { display: block; font-size: .9rem; margin-bottom: .35rem; color: #cbd5e1; }
        input[type="text"], input[type="email"], input[type="password"], input[type="file"], textarea {
            width: 100%;
            background: #0f172a;
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: .65rem .85rem;
            color: var(--text);
            font: inherit;
            margin-bottom: .5rem;
        }
        input[type="text"]:focus, input[type="email"]:focus, input[type="password"]:focus, textarea:focus { outline: 2px solid var(--accent); border-color: transparent; }
        .field-error { color: #fca5a5; font-size: .85rem; margin: -.25rem 0 .75rem; }
        .form-group { margin-bottom: .9rem; }
        .note-item {
            border: 1px solid var(--border);
            background: #0f172a;
            border-radius: 10px;
            padding: 1rem 1.25rem;
            margin-bottom: .9rem;
        }
        .note-head {
            display: flex;
            justify-content: space-between;
            align-items: start;
            gap: 1rem;
        }
        .note-head h3 { margin: 0 0 .25rem; font-size: 1.05rem; }
        .note-meta { color: var(--muted); font-size: .8rem; }
        pre {
            background: #020617;
            border: 1px solid #1e293b;
            border-radius: 10px;
            padding: 1rem;
            overflow-x: auto;
            font-size: .88rem;
        }
        .denova-alerts { margin-bottom: 1.25rem; }
        .denova-alert {
            padding: .8rem 1rem;
            border-radius: 10px;
            margin-bottom: .6rem;
            border: 1px solid transparent;
        }
        .denova-alert-success { background: rgba(16, 185, 129, .15); border-color: rgba(16, 185, 129, .4); color: #a7f3d0; }
        .denova-alert-warning { background: rgba(245, 158, 11, .15); border-color: rgba(245, 158, 11, .4); color: #fde68a; }
        .denova-alert-error { background: rgba(239, 68, 68, .15); border-color: rgba(239, 68, 68, .4); color: #fecaca; }
        .denova-alert-info { background: rgba(56, 189, 248, .15); border-color: rgba(56, 189, 248, .4); color: #bae6fd; }
        footer {
            text-align: center;
            color: var(--muted);
            font-size: .85rem;
            padding: 1rem 0 2rem;
        }
        code { background: #1e293b; padding: .15rem .4rem; border-radius: 5px; font-size: .9em; }
    </style>
</head>
<body>
    <header>
        <div class="nav">
            <a class="brand" href="/">DE<span>NOVA</span></a>
            <nav>
                <a href="/">Beranda</a>
                <a href="/notes">Catatan</a>
                <a href="/about">Tentang</a>
                <?php if (function_exists('AuthCheck') && AuthCheck()): ?>
                    <a href="/account">Akun</a>
                <?php else: ?>
                    <a href="/login">Masuk</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main>
        <?= RenderAlerts() ?>
        <?= $content ?? '' ?>
    </main>
    <footer>
        DENOVA v<?= Escape(\Denova\Core\Application::VERSION) ?> — Build the Web, Your Way.
    </footer>
</body>
</html>
