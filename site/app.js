const MODULES = [
    { name: 'database', ver: '0.4.0', cat: 'data', fns: 'DatabaseConnect, DatabaseQuery (join, leftJoin, groupBy, having), DatabaseSchemaCreate, DatabaseMigrate, DatabaseMigrateRollback' },
    { name: 'ui', ver: '0.1.0', cat: 'data', fns: 'RenderAlerts, RenderComponent, HtmlAttrs' },
    { name: 'validation', ver: '0.1.0', cat: 'security', fns: 'Validate (required, string, integer, email, url, min, max, in, regex)' },
    { name: 'session', ver: '0.1.0', cat: 'security', fns: 'SessionStart, SessionSet, SessionGet, SessionFlash, SessionRegenerate, SessionDestroy' },
    { name: 'authentication', ver: '0.1.0', cat: 'security', fns: 'AuthEnsureTable, AuthRegister, AuthAttempt, AuthCheck, AuthUser, AuthLogout, AuthRequireMiddleware' },
    { name: 'upload', ver: '0.1.0', cat: 'security', fns: 'UploadConfigure, UploadValidate, UploadStore, UploadDelete' },
    { name: 'middleware', ver: '0.2.0', cat: 'security', fns: 'SecurityHeadersMiddleware, RequestLoggerMiddleware, CsrfMiddleware, RequireJsonMiddleware' },
    { name: 'cache', ver: '0.1.1', cat: 'api', fns: 'CacheConfigure, CacheSet, CacheGet, CacheHas, CacheDelete, CacheRemember, CacheClear' },
    { name: 'api', ver: '0.1.1', cat: 'api', fns: 'ApiSuccess, ApiError, ApiPaginate, ApiCorsMiddleware, ApiRateLimitMiddleware' },
    { name: 'email', ver: '0.1.1', cat: 'api', fns: 'EmailConfigure, SendEmail' },
    { name: 'notification', ver: '0.2.0', cat: 'api', fns: 'NotificationConfigure, Notify, GetNotifications, MarkNotificationRead, NotificationCount, ClearNotifications' }
];

const API_ITEMS = [
    { id: 'env', group: 'Environment (v0.4.0)', sig: 'LoadEnv(string $path, bool $override = false): array / Env(string $key, mixed $default = null): mixed' },
    { id: 'config', group: 'Core & Config', sig: 'DenovaConfig(string|array $key, mixed $value = null): mixed' },
    { id: 'module', group: 'Core & Config', sig: 'UseModule(string $nameOrPath): array' },
    { id: 'route', group: 'Routing (v0.4.0)', sig: 'CreateRoute(string $method, string $path, callable|array $handler, array $middlewares = []): void' },
    { id: 'group', group: 'Routing (v0.4.0)', sig: 'CreateGroup(string $prefix, array|callable $middlewaresOrCallback, ?callable $callback = null): void' },
    { id: 'middleware', group: 'Routing', sig: 'UseMiddleware(callable $middleware): void' },
    { id: 'qb', group: 'Database (v0.4.0)', sig: 'DatabaseQuery(string $table, string $connection = "default"): DenovaQueryBuilder' },
    { id: 'schema', group: 'Database', sig: 'DatabaseSchemaCreate(string $table, array $columns, string $connection = "default"): void' },
    { id: 'migrate', group: 'Database', sig: 'DatabaseMigrate(string|array $source, string $connection = "default"): array' },
    { id: 'rollback', group: 'Database', sig: 'DatabaseMigrateRollback(string|array $source, int $steps = 1, string $connection = "default"): array' },
    { id: 'page', group: 'View & Response', sig: 'ShowPage(string $page, array $data = [], int $status = 200, ?string $layout = null): Response' },
    { id: 'json', group: 'View & Response', sig: 'JsonResponse(mixed $data, int $status = 200, array $headers = []): Response' },
    { id: 'redirect', group: 'View & Response', sig: 'Redirect(string $url, int $status = 302, bool $allowExternal = false): Response' },
    { id: 'escape', group: 'Security', sig: 'Escape(mixed $value): string' },
    { id: 'csrf', group: 'Security', sig: 'CsrfToken(): string / CsrfField(): string / VerifyCsrf(?string $token): bool' },
    { id: 'log', group: 'Runtime', sig: 'DenovaLog(string $message, string $level = "INFO", array $context = []): void' },
    { id: 'run', group: 'Runtime', sig: 'RunWeb(?Request $request = null): Response' }
];

const I18N = window.DENOVA_I18N || {};
const SUPPORTED_LANGS = ['id', 'en', 'es', 'ja', 'zh'];

function detectInitialLang() {
    const saved = localStorage.getItem('denova-lang');
    if (saved && SUPPORTED_LANGS.includes(saved)) return saved;
    const browser = (navigator.language || 'id').toLowerCase().slice(0, 2);
    if (SUPPORTED_LANGS.includes(browser)) return browser;
    return 'en';
}

let currentLang = detectInitialLang();
let activeStage = 'start';
let activeCat = 'all';

function t(key) {
    return I18N[currentLang]?.[key] ?? I18N.en?.[key] ?? I18N.id?.[key] ?? key;
}

function getStageInfo(key) {
    return I18N[currentLang]?.stages?.[key] ?? I18N.en?.stages?.[key] ?? I18N.id?.stages?.[key];
}

function getModuleDesc(name) {
    return I18N[currentLang]?.modulesDesc?.[name] ?? I18N.en?.modulesDesc?.[name] ?? I18N.id?.modulesDesc?.[name] ?? '';
}

function getApiDesc(id) {
    return I18N[currentLang]?.apiDesc?.[id] ?? I18N.en?.apiDesc?.[id] ?? I18N.id?.apiDesc?.[id] ?? '';
}

function applyLanguage(lang) {
    currentLang = SUPPORTED_LANGS.includes(lang) ? lang : 'en';
    localStorage.setItem('denova-lang', currentLang);
    htmlEl.setAttribute('lang', currentLang);
    document.title = t('metaTitle');

    const descMeta = document.querySelector('meta[name="description"]');
    if (descMeta) descMeta.setAttribute('content', t('metaDesc'));

    document.querySelectorAll('[data-i18n]').forEach((el) => {
        el.textContent = t(el.dataset.i18n);
    });
    document.querySelectorAll('[data-i18n-placeholder]').forEach((el) => {
        el.setAttribute('placeholder', t(el.dataset.i18nPlaceholder));
    });
    document.querySelectorAll('[data-i18n-aria]').forEach((el) => {
        el.setAttribute('aria-label', t(el.dataset.i18nAria));
    });
    document.querySelectorAll('[data-i18n-title]').forEach((el) => {
        el.setAttribute('title', t(el.dataset.i18nTitle));
    });

    if (langSelect) langSelect.value = currentLang;

    renderStage(activeStage);
    const q = searchInput ? searchInput.value : '';
    const modCount = renderModules(q);
    const apiCount = renderApi(q);
    updateSearchBanner(q, modCount, apiCount);
    updateQueryBuilder();
    updateExtensionManifest();
}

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

const langSelect = document.getElementById('lang-select');
if (langSelect) {
    langSelect.addEventListener('change', (e) => applyLanguage(e.target.value));
}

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
        btn.textContent = t('copied');
        btn.classList.add('copied');
        setTimeout(() => {
            btn.textContent = t('copy');
            btn.classList.remove('copied');
        }, 1400);
    } catch {
        btn.textContent = t('copyFailed');
    }
});

// Lifecycle stage switcher
const stageDetail = document.getElementById('stage-detail');
function renderStage(key) {
    activeStage = key;
    const info = getStageInfo(key);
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

// Render modules & API
const modulesGrid = document.getElementById('modules-grid');
const apiList = document.getElementById('api-list');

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
        const desc = getModuleDesc(m.name);
        const matchCat = activeCat === 'all' || m.cat === activeCat;
        const matchQuery = q === '' || `${m.name} ${desc} ${m.fns}`.toLowerCase().includes(q);
        return matchCat && matchQuery;
    });

    modulesGrid.innerHTML = filtered.length
        ? filtered.map((m) => `
            <article class="module-item">
                <div class="module-top">
                    <span class="module-name">${escapeHtml(m.name)}</span>
                    <span class="module-ver">v${escapeHtml(m.ver)}</span>
                </div>
                <p class="module-desc">${escapeHtml(getModuleDesc(m.name))}</p>
                <div class="module-fns">${escapeHtml(m.fns)}</div>
            </article>
        `).join('')
        : `<p class="module-desc">${escapeHtml(t('noModuleMatch'))}</p>`;

    return filtered.length;
}

function renderApi(query = '') {
    const q = query.trim().toLowerCase();
    const filtered = API_ITEMS.filter((item) => {
        const desc = getApiDesc(item.id);
        return q === '' || `${item.group} ${item.sig} ${desc}`.toLowerCase().includes(q);
    });

    apiList.innerHTML = filtered.length
        ? filtered.map((item) => `
            <article class="api-row">
                <div class="api-group">${escapeHtml(item.group)}</div>
                <div class="api-sig">${escapeHtml(item.sig)}</div>
                <p class="api-desc">${escapeHtml(getApiDesc(item.id))}</p>
            </article>
        `).join('')
        : `<p class="module-desc">${escapeHtml(t('noApiMatch'))}</p>`;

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

// Live search + interactive preview dropdown
const searchInput = document.getElementById('doc-search');
const searchBanner = document.getElementById('search-results-banner');
const searchDropdown = document.getElementById('search-dropdown');
const searchWrap = searchInput.closest('.search-wrap');
let searchMatches = [];
let searchActiveIndex = -1;

const SECTION_SHORTCUTS = [
    { id: 'overview', navKey: 'navOverview', keywords: 'home intro ringkasan hero' },
    { id: 'installation', navKey: 'navInstallation', keywords: 'install setup composer git clone php cli' },
    { id: 'quickstart', navKey: 'navQuickstart', keywords: 'quickstart start hello index.php serve' },
    { id: 'lifecycle', navKey: 'navLifecycle', keywords: 'lifecycle callback onwebstart onrequest onerror onroutenotfound onwebshutdown' },
    { id: 'deployment', navKey: 'navDeployment', keywords: 'deploy production apache htaccess nginx docker env' },
    { id: 'modules', navKey: 'navModules', keywords: 'modules usemodule database ui validation session auth upload middleware cache api email notification' },
    { id: 'query-builder', navKey: 'navQueryBuilder', keywords: 'query builder sql where join leftjoin groupby having orderby limit paginate' },
    { id: 'migrations', navKey: 'navMigrations', keywords: 'migration schema sqlite mysql rollback batch create table' },
    { id: 'extensions', navKey: 'navExtensions', keywords: 'extension community denova-module.json manifest slugger custom entry' },
    { id: 'api', navKey: 'navApi', keywords: 'api function reference loadenv env creategroup createroute showpage jsonresponse escape csrf' },
    { id: 'cli', navKey: 'navCli', keywords: 'cli command terminal make:controller make:migration make:module make:page serve' },
    { id: 'examples', navKey: 'navExamples', keywords: 'examples demo blog basic rest-api extension-demo' },
];

function escapeRegExp(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
}

function highlightMatch(text, query) {
    const safe = escapeHtml(text);
    const q = query.trim();
    if (!q) return safe;
    const re = new RegExp(`(${escapeRegExp(q)})`, 'ig');
    return safe.replace(re, '<mark>$1</mark>');
}

function getSearchIndex() {
    const items = [];

    // Sections
    SECTION_SHORTCUTS.forEach((sec) => {
        const heading = document.querySelector(`#${sec.id} h2, #${sec.id} h1`)?.textContent?.trim() || t(sec.navKey);
        items.push({
            type: 'section',
            badge: t('searchTypeSection'),
            title: heading,
            desc: `#${sec.id}`,
            searchText: `${heading} ${t(sec.navKey)} ${sec.id} ${sec.keywords}`.toLowerCase(),
            action: () => jumpToElement(document.getElementById(sec.id)),
        });
    });

    // Modules
    MODULES.forEach((m) => {
        const desc = getModuleDesc(m.name);
        items.push({
            type: 'module',
            badge: t('searchTypeModule'),
            title: m.name,
            desc: desc,
            searchText: `${m.name} v${m.ver} ${desc} ${m.fns}`.toLowerCase(),
            action: () => {
                // Ensure module is visible regardless of active category filter
                if (activeCat !== 'all') {
                    activeCat = 'all';
                    document.querySelectorAll('.filter-btn').forEach((b) => b.classList.toggle('active', b.dataset.cat === 'all'));
                    renderModules(searchInput.value);
                }
                const card = Array.from(modulesGrid.querySelectorAll('.module-item'))
                    .find((el) => el.querySelector('.module-name')?.textContent?.trim() === m.name);
                jumpToElement(card || document.getElementById('modules'));
            },
        });
    });

    // API items
    API_ITEMS.forEach((item) => {
        const desc = getApiDesc(item.id);
        items.push({
            type: 'api',
            badge: t('searchTypeApi'),
            title: item.sig,
            desc: desc,
            searchText: `${item.group} ${item.sig} ${desc}`.toLowerCase(),
            action: () => {
                const card = Array.from(apiList.querySelectorAll('.api-row'))
                    .find((el) => el.querySelector('.api-sig')?.textContent?.trim() === item.sig);
                jumpToElement(card || document.getElementById('api'));
            },
        });
    });

    // CLI commands
    document.querySelectorAll('#cli tbody tr').forEach((row) => {
        const cols = row.querySelectorAll('td');
        if (cols.length < 2) return;
        const cmd = cols[0].textContent.trim();
        const desc = cols[1].textContent.trim();
        items.push({
            type: 'cli',
            badge: t('searchTypeCli'),
            title: cmd,
            desc: desc,
            searchText: `${cmd} ${desc} cli`.toLowerCase(),
            action: () => jumpToElement(row),
        });
    });

    // Examples
    document.querySelectorAll('#examples .example-item').forEach((card) => {
        const title = card.querySelector('h3 code')?.textContent?.trim() || card.querySelector('h3')?.textContent?.trim() || '';
        const desc = card.querySelector('p')?.textContent?.trim() || '';
        items.push({
            type: 'example',
            badge: t('searchTypeExample'),
            title,
            desc,
            searchText: `${title} ${desc} example`.toLowerCase(),
            action: () => jumpToElement(card),
        });
    });

    return items;
}

function getPopularSearchItems() {
    const wanted = [
        { type: 'section', match: '#installation' },
        { type: 'api', match: 'LoadEnv' },
        { type: 'api', match: 'CreateGroup' },
        { type: 'api', match: 'DatabaseQuery' },
        { type: 'section', match: '#deployment' },
        { type: 'example', match: 'examples/blog' },
    ];
    const all = getSearchIndex();
    const picks = [];
    wanted.forEach((w) => {
        const found = all.find((it) => it.type === w.type && (`${it.title} ${it.desc}`).includes(w.match));
        if (found) picks.push(found);
    });
    return picks;
}

function rankSearchMatches(query) {
    const q = query.trim().toLowerCase();
    if (!q) return getPopularSearchItems();

    const scored = [];
    getSearchIndex().forEach((item) => {
        const titleLow = item.title.toLowerCase();
        const descLow = item.desc.toLowerCase();
        if (!item.searchText.includes(q)) return;

        let score = 1;
        if (titleLow === q) score = 100;
        else if (titleLow.startsWith(q)) score = 60;
        else if (titleLow.includes(q)) score = 35;
        else if (descLow.includes(q)) score = 15;
        if (item.type === 'api' || item.type === 'module') score += 4;
        scored.push({ item, score });
    });

    scored.sort((a, b) => b.score - a.score);
    return scored.slice(0, 10).map((s) => s.item);
}

function closeSearchDropdown() {
    if (!searchDropdown) return;
    searchDropdown.classList.add('hidden');
    searchInput.setAttribute('aria-expanded', 'false');
    searchActiveIndex = -1;
}

function jumpToElement(el) {
    if (!el) return;
    closeSearchDropdown();
    el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    el.classList.remove('search-target-highlight');
    // Force reflow so pulse restarts cleanly on repeat jumps
    void el.offsetWidth;
    el.classList.add('search-target-highlight');
    setTimeout(() => el.classList.remove('search-target-highlight'), 1700);
}

function renderSearchDropdown(query = '') {
    if (!searchDropdown) return;
    const q = query.trim();
    searchMatches = rankSearchMatches(q);
    searchActiveIndex = searchMatches.length > 0 ? 0 : -1;

    const headText = q === ''
        ? t('searchQuickTitle')
        : t('searchResultsTitle').replace('{n}', String(searchMatches.length));

    const bodyHtml = searchMatches.length > 0
        ? `<div class="search-dropdown-list">${searchMatches.map((item, idx) => `
            <button type="button" class="search-result-item${idx === searchActiveIndex ? ' active' : ''}" role="option" data-search-idx="${idx}">
                <div class="search-result-top">
                    <span class="search-result-title">${highlightMatch(item.title, q)}</span>
                    <span class="search-result-badge">${escapeHtml(item.badge)}</span>
                </div>
                <span class="search-result-desc">${highlightMatch(item.desc, q)}</span>
            </button>
        `).join('')}</div>`
        : `<div class="search-empty">${escapeHtml(t('searchNoPreview').replace('{q}', q))}</div>`;

    const footHtml = `
        <div class="search-dropdown-foot">
            <span><kbd>↑</kbd><kbd>↓</kbd> ${escapeHtml(t('searchHintNav'))}</span>
            <span><kbd>Enter</kbd> ${escapeHtml(t('searchHintEnter'))}</span>
            <span><kbd>Esc</kbd> ${escapeHtml(t('searchHintEsc'))}</span>
        </div>
    `;

    searchDropdown.innerHTML = `<div class="search-dropdown-head">${escapeHtml(headText)}</div>${bodyHtml}${footHtml}`;
    searchDropdown.classList.remove('hidden');
    searchInput.setAttribute('aria-expanded', 'true');
}

function updateActiveSearchItem() {
    if (!searchDropdown) return;
    const items = searchDropdown.querySelectorAll('.search-result-item');
    items.forEach((el, idx) => {
        const isActive = idx === searchActiveIndex;
        el.classList.toggle('active', isActive);
        if (isActive) el.scrollIntoView({ block: 'nearest' });
    });
}

function updateSearchBanner(q, modCount, apiCount) {
    if (q.trim() === '') {
        searchBanner.classList.add('hidden');
    } else {
        searchBanner.textContent = t('searchBanner')
            .replace('{mods}', String(modCount))
            .replace('{apis}', String(apiCount))
            .replace('{q}', q.trim());
        searchBanner.classList.remove('hidden');
    }
}

searchInput.addEventListener('focus', () => {
    renderSearchDropdown(searchInput.value);
});

searchInput.addEventListener('input', () => {
    const q = searchInput.value;
    const modCount = renderModules(q);
    const apiCount = renderApi(q);
    updateSearchBanner(q, modCount, apiCount);
    renderSearchDropdown(q);
});

searchInput.addEventListener('keydown', (e) => {
    if (e.key === 'ArrowDown') {
        e.preventDefault();
        if (searchDropdown.classList.contains('hidden')) {
            renderSearchDropdown(searchInput.value);
            return;
        }
        if (searchMatches.length === 0) return;
        searchActiveIndex = (searchActiveIndex + 1) % searchMatches.length;
        updateActiveSearchItem();
    } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        if (searchMatches.length === 0) return;
        searchActiveIndex = (searchActiveIndex - 1 + searchMatches.length) % searchMatches.length;
        updateActiveSearchItem();
    } else if (e.key === 'Enter') {
        e.preventDefault();
        if (searchDropdown.classList.contains('hidden')) {
            renderSearchDropdown(searchInput.value);
        }
        const target = searchMatches[searchActiveIndex >= 0 ? searchActiveIndex : 0];
        if (target) {
            target.action();
        }
    } else if (e.key === 'Escape') {
        if (!searchDropdown.classList.contains('hidden')) {
            closeSearchDropdown();
        } else if (searchInput.value !== '') {
            searchInput.value = '';
            searchInput.dispatchEvent(new Event('input'));
            closeSearchDropdown();
        } else {
            searchInput.blur();
        }
    }
});

if (searchDropdown) {
    searchDropdown.addEventListener('click', (e) => {
        const btn = e.target.closest('.search-result-item');
        if (!btn) return;
        const idx = parseInt(btn.dataset.searchIdx, 10);
        if (searchMatches[idx]) searchMatches[idx].action();
    });
}

document.addEventListener('click', (e) => {
    if (searchWrap && !searchWrap.contains(e.target)) {
        closeSearchDropdown();
    }
});

document.addEventListener('keydown', (e) => {
    if (e.key === '/' && document.activeElement !== searchInput && !['INPUT', 'TEXTAREA', 'SELECT'].includes(document.activeElement.tagName)) {
        e.preventDefault();
        searchInput.focus();
        renderSearchDropdown(searchInput.value);
    }
});

// Interactive Query Builder preview (supports table.col and AS aliases)
const identRe = /^[a-zA-Z_][a-zA-Z0-9_]*$/;
const qualifiedRe = /^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/;
const selectExprRe = /^(?:\*|[a-zA-Z_][a-zA-Z0-9_]*\.\*|[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?(?:\s+AS\s+[a-zA-Z_][a-zA-Z0-9_]*)?)$/i;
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
    if (!identRe.test(table)) errors.push(`table "${table}"`);

    const cols = rawCols === '' ? ['*'] : rawCols.split(',').map((c) => c.trim()).filter(Boolean);
    cols.forEach((c) => {
        if (!selectExprRe.test(c)) errors.push(`SELECT "${c}"`);
    });
    if (whereCol !== '' && !qualifiedRe.test(whereCol)) errors.push(`WHERE "${whereCol}"`);
    if (orderCol !== '' && !qualifiedRe.test(orderCol)) errors.push(`ORDER BY "${orderCol}"`);

    if (errors.length > 0) {
        qbError.textContent = t('qbErrPrefix') + errors.join(', ');
        qbError.classList.remove('hidden');
        qbPhpOut.textContent = '// InvalidArgumentException: Unsafe SQL identifier';
        qbSqlOut.textContent = t('qbBlocked');
        return;
    }

    qbError.classList.add('hidden');
    const safeLimit = Number.isFinite(limitVal) && limitVal >= 0 ? limitVal : null;
    const hasJoin = table === 'posts' && cols.some((c) => c.toLowerCase().startsWith('users.'));
    const phpLines = [`$rows = DatabaseQuery('${table}')`];
    if (!(cols.length === 1 && cols[0] === '*')) {
        phpLines.push(`    ->select(${cols.map((c) => `'${c}'`).join(', ')})`);
    }
    if (hasJoin) {
        phpLines.push("    ->leftJoin('users', 'posts.author_id', '=', 'users.id')");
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
    if (hasJoin) {
        sql += ' LEFT JOIN users ON posts.author_id = users.id';
    }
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
        errors.push(`Invalid extension name: "${name}"`);
    }
    if (entry !== '' && (entry.startsWith('/') || /^[a-zA-Z]:/.test(entry) || entry.includes('..'))) {
        errors.push(`Unsafe entry path: "${entry}"`);
    }

    extPathLabel.textContent = `modules/${extNameRe.test(name) ? name : 'your-ext'}/denova-module.json`;

    if (errors.length > 0) {
        extError.textContent = errors.join(' | ');
        extError.classList.remove('hidden');
        extJsonOut.textContent = '// Fix invalid fields above to generate manifest.';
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

// Deployment tabs
document.querySelectorAll('.deploy-tab').forEach((tab) => {
    tab.addEventListener('click', () => {
        const target = tab.dataset.deploy;
        document.querySelectorAll('.deploy-tab').forEach((t) => t.classList.remove('active'));
        tab.classList.add('active');
        document.querySelectorAll('.deploy-panel').forEach((panel) => {
            panel.classList.toggle('hidden', panel.dataset.deployPanel !== target);
        });
    });
});

// Initialize language & dynamic views
applyLanguage(currentLang);
