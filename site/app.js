const LIFECYCLE_STAGES = {
    start: {
        title: 'OnWebStart(callable $callback)',
        desc: 'Dijalankan pertama kali saat aplikasi dimulai. Gunakan untuk inisialisasi koneksi database (DatabaseConnect), menjalankan migrasi schema, atau konfigurasi modul seperti CacheConfigure() dan EmailConfigure().'
    },
    ready: {
        title: 'OnWebReady(callable $callback)',
        desc: 'Dijalankan setelah seluruh setup awal selesai dan sebelum request mulai diproses. Cocok untuk logging kesiapan atau pendaftaran state runtime.'
    },
    request: {
        title: 'OnRequest(callable $callback)',
        desc: 'Dipanggil pada setiap request masuk dengan parameter Denova\\Core\\Request. Berguna untuk audit, header kustom, atau pencatatan awal.'
    },
    route: {
        title: 'CreateRoute(...) & UseMiddleware(...)',
        desc: 'Router mencocokkan metode HTTP dan parameter dinamis (misalnya /tasks/{id}). Middleware global dan route berjalan secara berurutan sebelum handler utama dieksekusi.'
    },
    notfound: {
        title: 'OnRouteNotFound(callable $callback)',
        desc: 'Dipicu ketika tidak ada route yang cocok (404). Pada aplikasi web tampilkan halaman not_found, pada REST API kembalikan ApiError(..., 404).'
    },
    error: {
        title: 'OnError(callable $callback)',
        desc: 'Menangani HttpException maupun exception tak terduga. Detail stack trace otomatis disembunyikan ketika app.debug = false agar aman di produksi.'
    },
    shutdown: {
        title: 'OnWebShutdown(callable $callback)',
        desc: 'Dijalankan terakhir setelah response selesai dikirim. Ideal untuk cleanup atau flushing metrik/log akhir.'
    }
};

const MODULES = [
    { name: 'database', ver: '0.3.0', cat: 'data', desc: 'PDO SQLite/MySQL dengan prepared statements, fluent query builder, dan migrasi schema batch.', fns: 'DatabaseConnect, DatabaseQuery, DatabaseSchemaCreate, DatabaseMigrate, DatabaseMigrateRollback, DatabaseTransaction' },
    { name: 'ui', ver: '0.1.0', cat: 'data', desc: 'Rendering alert flash, komponen PHP modular, dan penyusunan atribut HTML bebas XSS.', fns: 'RenderAlerts, RenderComponent, HtmlAttrs' },
    { name: 'validation', ver: '0.1.0', cat: 'security', desc: 'Validasi input server-side deklaratif dengan sanitasi tipe otomatis.', fns: 'Validate (required, string, integer, email, url, min, max, in, regex)' },
    { name: 'session', ver: '0.1.0', cat: 'security', desc: 'Manajemen session PHP dengan default cookie aman (HttpOnly, SameSite=Lax, strict mode).', fns: 'SessionStart, SessionSet, SessionGet, SessionFlash, SessionRegenerate, SessionDestroy' },
    { name: 'authentication', ver: '0.1.0', cat: 'security', desc: 'Registrasi, login, logout, hashing password_hash/password_verify, rotasi session, dan middleware proteksi.', fns: 'AuthEnsureTable, AuthRegister, AuthAttempt, AuthCheck, AuthUser, AuthLogout, AuthRequireMiddleware' },
    { name: 'upload', ver: '0.1.0', cat: 'security', desc: 'Upload aman dengan validasi MIME asli (finfo), allowlist ekstensi, batas ukuran, dan nama file acak.', fns: 'UploadConfigure, UploadValidate, UploadStore, UploadDelete' },
    { name: 'middleware', ver: '0.2.0', cat: 'security', desc: 'Preset middleware keamanan, pencatatan durasi request, CSRF, dan validasi Content-Type JSON.', fns: 'SecurityHeadersMiddleware, RequestLoggerMiddleware, CsrfMiddleware, RequireJsonMiddleware' },
    { name: 'cache', ver: '0.1.1', cat: 'api', desc: 'Cache driver file/memory JSON-safe (tanpa serialize) dengan TTL dan hash SHA-256.', fns: 'CacheConfigure, CacheSet, CacheGet, CacheHas, CacheDelete, CacheRemember, CacheClear' },
    { name: 'api', ver: '0.1.1', cat: 'api', desc: 'Helper JSON REST API konsisten, paginasi, middleware CORS, dan rate limiting.', fns: 'ApiSuccess, ApiError, ApiPaginate, ApiCorsMiddleware, ApiRateLimitMiddleware' },
    { name: 'email', ver: '0.1.1', cat: 'api', desc: 'Pengiriman email driver log/mail dengan pencegahan CRLF header injection.', fns: 'EmailConfigure, SendEmail' },
    { name: 'notification', ver: '0.2.0', cat: 'api', desc: 'Notifikasi multi-channel (in_app, log, email) dengan pelacakan status baca.', fns: 'NotificationConfigure, Notify, GetNotifications, MarkNotificationRead, NotificationCount, ClearNotifications' }
];

const API_ITEMS = [
    { group: 'Core & Konfigurasi', sig: 'DenovaConfig(string|array $key, mixed $value = null): mixed', desc: 'Membaca, mengubah (dot notation), atau menggabungkan konfigurasi aplikasi aktif.' },
    { group: 'Core & Konfigurasi', sig: 'UseModule(string $nameOrPath): array', desc: 'Memuat modul berdasarkan nama (mendukung denova-module.json dan module.json) atau path eksplisit.' },
    { group: 'Routing', sig: 'CreateRoute(string $method, string $path, callable $handler, array $middlewares = []): void', desc: 'Mendaftarkan route HTTP dengan parameter dinamis seperti /tasks/{id}.' },
    { group: 'Routing', sig: 'UseMiddleware(callable $middleware): void', desc: 'Menambahkan middleware global yang dijalankan pada setiap route yang cocok.' },
    { group: 'Database (v0.3.0)', sig: 'DatabaseQuery(string $table, string $connection = "default"): DenovaQueryBuilder', desc: 'Memulai query builder fluent 100% berparameter (where, whereIn, orderBy, limit, paginate, insert, update, delete).' },
    { group: 'Database (v0.3.0)', sig: 'DatabaseSchemaCreate(string $table, array $columns, string $connection = "default"): void', desc: 'Membuat tabel dengan definisi kolom portabel SQLite dan MySQL.' },
    { group: 'Database (v0.3.0)', sig: 'DatabaseMigrate(string|array $source, string $connection = "default"): array', desc: 'Menjalankan migrasi pending dalam batch baru dan mencatatnya di tabel denova_migrations.' },
    { group: 'Database (v0.3.0)', sig: 'DatabaseMigrateRollback(string|array $source, int $steps = 1, string $connection = "default"): array', desc: 'Membatalkan batch migrasi terbaru secara terbalik menggunakan handler down().' },
    { group: 'View & Response', sig: 'ShowPage(string $page, array $data = [], int $status = 200, ?string $layout = null): Response', desc: 'Merender template halaman PHP di dalam layout tanpa risiko path traversal.' },
    { group: 'View & Response', sig: 'JsonResponse(mixed $data, int $status = 200, array $headers = []): Response', desc: 'Mengembalikan response JSON UTF-8 yang konsisten.' },
    { group: 'View & Response', sig: 'Redirect(string $url, int $status = 302, bool $allowExternal = false): Response', desc: 'Redirect aman yang memblokir open redirect eksternal dan injeksi CRLF secara default.' },
    { group: 'Keamanan', sig: 'Escape(mixed $value): string', desc: 'Escaping HTML aman (ENT_QUOTES | ENT_SUBSTITUTE, UTF-8) untuk mencegah XSS.' },
    { group: 'Keamanan', sig: 'CsrfToken(): string / CsrfField(): string / VerifyCsrf(?string $token): bool', desc: 'Pembuatan dan verifikasi token CSRF acak kriptografis menggunakan hash_equals().' },
    { group: 'Runtime', sig: 'DenovaLog(string $message, string $level = "INFO", array $context = []): void', desc: 'Mencatat log terstruktur UTC (DEBUG, INFO, WARNING, ERROR).' },
    { group: 'Runtime', sig: 'RunWeb(?Request $request = null): Response', desc: 'Menjalankan lifecycle penuh aplikasi dan mengirim HTTP response.' }
];

// Theme toggle
const htmlEl = document.documentElement;
const savedTheme = localStorage.getItem('denova-theme');
if (savedTheme === 'dark' || savedTheme === 'light') {
    htmlEl.setAttribute('data-theme', savedTheme);
}

document.getElementById('theme-toggle').addEventListener('click', () => {
    const next = htmlEl.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    htmlEl.setAttribute('data-theme', next);
    localStorage.setItem('denova-theme', next);
});

// Mobile sidebar toggle
const sidebar = document.getElementById('sidebar');
document.getElementById('menu-toggle').addEventListener('click', () => {
    sidebar.classList.toggle('open');
});
sidebar.querySelectorAll('.nav-link').forEach((link) => {
    link.addEventListener('click', () => sidebar.classList.remove('open'));
});

// Active nav tracking on scroll
const navLinks = Array.from(document.querySelectorAll('.nav-link'));
const sections = navLinks.map((a) => document.querySelector(a.getAttribute('href'))).filter(Boolean);
const observer = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
        if (!entry.isIntersecting) return;
        const id = entry.target.getAttribute('id');
        navLinks.forEach((l) => l.classList.toggle('active', l.getAttribute('href') === `#${id}`));
    });
}, { rootMargin: '-25% 0px -65% 0px' });
sections.forEach((s) => observer.observe(s));

// Copy buttons
document.addEventListener('click', async (event) => {
    const btn = event.target.closest('.copy-btn');
    if (!btn) return;
    const code = btn.closest('.code-block')?.querySelector('code')?.textContent ?? '';
    try {
        await navigator.clipboard.writeText(code);
        const prev = btn.textContent;
        btn.textContent = 'Tersalin';
        btn.classList.add('copied');
        setTimeout(() => {
            btn.textContent = prev;
            btn.classList.remove('copied');
        }, 1400);
    } catch {
        btn.textContent = 'Gagal';
    }
});

// Lifecycle stage switcher
const stageDetail = document.getElementById('stage-detail');
function renderStage(key) {
    const info = LIFECYCLE_STAGES[key];
    if (!info) return;
    stageDetail.innerHTML = `<h3>${escapeHtml(info.title)}</h3><p>${escapeHtml(info.desc)}</p>`;
}
document.querySelectorAll('.stage-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.stage-btn').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        renderStage(btn.dataset.stage);
    });
});
renderStage('start');

// Render modules & API
const modulesGrid = document.getElementById('modules-grid');
const apiList = document.getElementById('api-list');
let activeCat = 'all';

function escapeHtml(str) {
    return String(str)
        .replaceAll('&', '&amp;')
        .replaceAll('<', '&lt;')
        .replaceAll('>', '&gt;')
        .replaceAll('"', '&quot;');
}

function renderModules(query = '') {
    const q = query.trim().toLowerCase();
    const filtered = MODULES.filter((m) => {
        const matchCat = activeCat === 'all' || m.cat === activeCat;
        const matchQuery = q === '' || `${m.name} ${m.desc} ${m.fns}`.toLowerCase().includes(q);
        return matchCat && matchQuery;
    });

    modulesGrid.innerHTML = filtered.length
        ? filtered.map((m) => `
            <article class="module-item">
                <div class="module-top">
                    <span class="module-name">${escapeHtml(m.name)}</span>
                    <span class="module-ver">v${escapeHtml(m.ver)}</span>
                </div>
                <p class="module-desc">${escapeHtml(m.desc)}</p>
                <div class="module-fns">${escapeHtml(m.fns)}</div>
            </article>
        `).join('')
        : '<p class="module-desc">Tidak ada modul yang cocok dengan pencarian Anda.</p>';

    return filtered.length;
}

function renderApi(query = '') {
    const q = query.trim().toLowerCase();
    const filtered = API_ITEMS.filter((item) => {
        return q === '' || `${item.group} ${item.sig} ${item.desc}`.toLowerCase().includes(q);
    });

    apiList.innerHTML = filtered.length
        ? filtered.map((item) => `
            <article class="api-row">
                <div class="api-group">${escapeHtml(item.group)}</div>
                <div class="api-sig">${escapeHtml(item.sig)}</div>
                <p class="api-desc">${escapeHtml(item.desc)}</p>
            </article>
        `).join('')
        : '<p class="module-desc">Tidak ada fungsi API yang cocok dengan pencarian Anda.</p>';

    return filtered.length;
}

document.querySelectorAll('.filter-btn').forEach((btn) => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.filter-btn').forEach((b) => b.classList.remove('active'));
        btn.classList.add('active');
        activeCat = btn.dataset.cat;
        renderModules(searchInput.value);
    });
});

// Live search
const searchInput = document.getElementById('doc-search');
const searchBanner = document.getElementById('search-results-banner');

searchInput.addEventListener('input', () => {
    const q = searchInput.value;
    const modCount = renderModules(q);
    const apiCount = renderApi(q);
    if (q.trim() === '') {
        searchBanner.classList.add('hidden');
    } else {
        searchBanner.textContent = `Menampilkan ${modCount} modul dan ${apiCount} entri API untuk "${q.trim()}".`;
        searchBanner.classList.remove('hidden');
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === '/' && document.activeElement !== searchInput && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
        e.preventDefault();
        searchInput.focus();
    }
    if (e.key === 'Escape' && document.activeElement === searchInput) {
        searchInput.value = '';
        searchInput.dispatchEvent(new Event('input'));
        searchInput.blur();
    }
});

renderModules();
renderApi();

// Interactive Query Builder preview
const identRe = /^[a-zA-Z_][a-zA-Z0-9_]*$/;
const qbIds = ['qb-table', 'qb-select', 'qb-where-col', 'qb-where-op', 'qb-where-val', 'qb-order-col', 'qb-order-dir', 'qb-limit'];
const qbPhpOut = document.getElementById('qb-php-out');
const qbSqlOut = document.getElementById('qb-sql-out');
const qbError = document.getElementById('qb-error');

function updateQueryBuilder() {
    const table = document.getElementById('qb-table').value.trim();
    const rawCols = document.getElementById('qb-select').value.trim();
    const whereCol = document.getElementById('qb-where-col').value.trim();
    const whereOp = document.getElementById('qb-where-op').value;
    const whereVal = document.getElementById('qb-where-val').value;
    const orderCol = document.getElementById('qb-order-col').value.trim();
    const orderDir = document.getElementById('qb-order-dir').value;
    const limitVal = parseInt(document.getElementById('qb-limit').value, 10);

    const errors = [];
    if (!identRe.test(table)) errors.push(`Nama tabel tidak aman: "${table}"`);

    const cols = rawCols === '' ? ['*'] : rawCols.split(',').map((c) => c.trim()).filter(Boolean);
    cols.forEach((c) => {
        if (c !== '*' && !identRe.test(c)) errors.push(`Nama kolom SELECT tidak aman: "${c}"`);
    });
    if (whereCol !== '' && !identRe.test(whereCol)) errors.push(`Nama kolom WHERE tidak aman: "${whereCol}"`);
    if (orderCol !== '' && !identRe.test(orderCol)) errors.push(`Nama kolom ORDER BY tidak aman: "${orderCol}"`);

    if (errors.length > 0) {
        qbError.textContent = 'DatabaseAssertIdentifier() menolak input — ' + errors.join('; ');
        qbError.classList.remove('hidden');
        qbPhpOut.textContent = '// InvalidArgumentException: Unsafe SQL identifier';
        qbSqlOut.textContent = '-- Query diblokir sebelum dieksekusi';
        return;
    }

    qbError.classList.add('hidden');
    const safeLimit = Number.isFinite(limitVal) && limitVal >= 0 ? limitVal : null;
    const phpLines = [`$rows = DatabaseQuery('${table}')`];
    if (!(cols.length === 1 && cols[0] === '*')) {
        phpLines.push(`    ->select(${cols.map((c) => `'${c}'`).join(', ')})`);
    }
    if (whereCol !== '') {
        const escapedVal = whereVal.replaceAll('\\', '\\\\').replaceAll("'", "\\'");
        phpLines.push(whereOp === '='
            ? `    ->where('${whereCol}', '${escapedVal}')`
            : `    ->where('${whereCol}', '${whereOp}', '${escapedVal}')`);
    }
    if (orderCol !== '') {
        phpLines.push(`    ->orderBy('${orderCol}', '${orderDir}')`);
    }
    if (safeLimit !== null) {
        phpLines.push(`    ->limit(${safeLimit})`);
    }
    phpLines.push('    ->get();');
    qbPhpOut.textContent = phpLines.join('\n');

    let sql = `SELECT ${cols.join(', ')} FROM ${table}`;
    const params = {};
    if (whereCol !== '') {
        sql += ` WHERE ${whereCol} ${whereOp} :qb_1`;
        params[':qb_1'] = whereVal;
    }
    if (orderCol !== '') {
        sql += ` ORDER BY ${orderCol} ${orderDir}`;
    }
    if (safeLimit !== null) {
        sql += ` LIMIT ${safeLimit}`;
    }
    qbSqlOut.textContent = `${sql}\n\n// Bound params\n${JSON.stringify(params, null, 2)}`;
}

qbIds.forEach((id) => {
    document.getElementById(id).addEventListener('input', updateQueryBuilder);
    document.getElementById(id).addEventListener('change', updateQueryBuilder);
});
updateQueryBuilder();

// Interactive denova-module.json manifest builder
const extNameRe = /^[a-z0-9_-]+$/;
const extIds = ['ext-name', 'ext-version', 'ext-author', 'ext-denova', 'ext-entry', 'ext-desc'];
const extJsonOut = document.getElementById('ext-json-out');
const extPathLabel = document.getElementById('ext-path-label');
const extError = document.getElementById('ext-error');

function updateExtensionManifest() {
    const name = document.getElementById('ext-name').value.trim().toLowerCase();
    const version = document.getElementById('ext-version').value.trim() || '0.1.0';
    const author = document.getElementById('ext-author').value.trim();
    const denova = document.getElementById('ext-denova').value.trim();
    const entry = document.getElementById('ext-entry').value.trim().replaceAll('\\', '/');
    const desc = document.getElementById('ext-desc').value.trim();
    const requires = Array.from(document.querySelectorAll('input[name="ext-req"]:checked')).map((el) => el.value);

    const errors = [];
    if (!extNameRe.test(name)) {
        errors.push(`Nama ekstensi tidak valid: "${name}" (gunakan huruf kecil, angka, -, _).`);
    }
    if (entry !== '' && (entry.startsWith('/') || /^[a-zA-Z]:/.test(entry) || entry.includes('..'))) {
        errors.push(`Path entry "${entry}" ditolak karena berisiko path traversal.`);
    }

    extPathLabel.textContent = `modules/${extNameRe.test(name) ? name : 'your-ext'}/denova-module.json`;

    if (errors.length > 0) {
        extError.textContent = 'Validasi manifest gagal — ' + errors.join(' ');
        extError.classList.remove('hidden');
        extJsonOut.textContent = '// Perbaiki field di atas untuk menghasilkan manifest valid.';
        return;
    }

    extError.classList.add('hidden');
    const manifest = {
        name,
        version,
        description: desc || `Community DENOVA extension: ${name}.`,
    };
    if (author !== '') manifest.author = author;
    manifest.license = 'MIT';
    if (denova !== '') manifest.denova = denova;
    manifest.entry = entry || 'module.php';
    manifest.requires = requires;
    manifest.tags = ['community', 'extension'];

    extJsonOut.textContent = JSON.stringify(manifest, null, 4);
}

extIds.forEach((id) => {
    document.getElementById(id).addEventListener('input', updateExtensionManifest);
});
document.querySelectorAll('input[name="ext-req"]').forEach((el) => {
    el.addEventListener('change', updateExtensionManifest);
});
updateExtensionManifest();

// Installation method tabs
document.querySelectorAll('.install-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
        const target = tab.dataset.install;
        document.querySelectorAll('.install-tab').forEach((t) => t.classList.remove('active'));
        tab.classList.add('active');
        document.querySelectorAll('.install-panel').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.panel !== target);
        });
    });
});
