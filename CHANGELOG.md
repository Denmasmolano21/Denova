# Changelog

Semua perubahan penting pada proyek **DENOVA** dicatat di dokumen ini.
Proyek mengikuti [Semantic Versioning](https://semver.org/).

## [0.4.0] - 2026-12-26 (Experimental)

### Added
- **Environment Loader (`core/Env.php`):** menambahkan `LoadEnv($path, $override = false)`, `Env($key, $default = null)`, template `.env.example`, dan auto-load `.env` pada `Application::__construct()` untuk `APP_NAME`, `APP_ENV`, `APP_DEBUG`, dan `APP_ALLOW_EXTERNAL_REDIRECTS`.
- **Route Groups & Controller Binding:** menambahkan `CreateGroup($prefix, $middlewaresOrCallback, $callback)` (termasuk *nested groups* dan proteksi stack via `try/finally`) serta dukungan `[UserController::class, 'index']` di `Router` dan `CreateRoute()` (dengan petunjuk penggunaan di `cli/denova make:controller`).
- **Query Builder Joins & Aggregations (`modules/database/QueryBuilder.php`):** menambahkan `join()`, `leftJoin()`, `groupBy()`, `having()`, dukungan identifier berkualifikasi `table.col`, alias `AS`, agregat aman (`COUNT`, `SUM`, `AVG`, `MIN`, `MAX`), serta akurasi `count()`/`paginate()` saat menggunakan `JOIN`/`GROUP BY`.
- **Showcase Mini Blog (`examples/blog/`):** contoh aplikasi nyata lengkap yang menggabungkan `.env`, `DatabaseMigrate()`, Auth, CSRF, `CreateGroup()`, Controller Binding, `leftJoin()`/`groupBy()`/`having()`, dan ekstensi `slugger`.
- **Deployment Docs & Packagist Readiness:** menambahkan PHP `8.4` dan `composer validate --strict` ke `.github/workflows/ci.yml`, melengkapi metadata `composer.json` (`homepage`, `readme`, `authors`, `support`), serta panduan deployment **Apache `.htaccess`**, **Nginx**, dan **Docker** di `docs/security.md` dan `site/`.
- **Dokumentasi Multi-Bahasa (`site/i18n.js`):** menambahkan pemilih bahasa interaktif di situs dokumentasi (`ID` Bahasa Indonesia, `EN` English, `ES` Español, `JA` 日本語, `ZH` 中文).
- **Automated Tests:** menambahkan `tests/modules/v040_features_test.php`.

### Changed
- Menyelaraskan `Application::VERSION` dan `modules/database/module.json` ke `0.4.0`.

## [0.3.1] - 2026-12-26 (Experimental)

### Added
- **CLI Migrasi Database:** menambahkan `make:migration <name>`, `migrate`, `migrate:rollback`, dan `migrate:status` pada `cli/denova` (mendukung opsi `--db=` dan `--dir=`, serta validasi keberadaan folder sebelum membuka database).
- **Contoh Ekstensi Komunitas (`examples/extension-demo/`):** contoh aplikasi runnable yang memuat ekstensi `slugger` melalui `denova-module.json` dengan custom entry `src/bootstrap.php`.
- **Manifest Builder Interaktif (`site/`):** menambahkan generator `denova-module.json` live lengkap dengan validasi anti *path traversal* dan daftar perintah CLI migrasi.
- **README Docs Badge:** menambahkan badge dokumentasi GitHub Pages ke `README.md`.
- **Automated Tests:** menambahkan `tests/modules/cli_migrations_test.php`.

### Changed
- Memperbarui `examples/rest-api/index.php` agar menggunakan `DatabaseSchemaCreate()` dan `DatabaseQuery()->paginate()`, `where()`, `first()`, `insert()`, `update()`, serta `delete()` (plus filter query `?status=`).
- Menyelaraskan `Application::VERSION` ke `0.3.1`.

## [0.3.0] - 2026-12-26 (Experimental)

### Added
- **Query Builder (`modules/database/QueryBuilder.php`):** `DatabaseQuery($table)` fluent 100% berparameter dengan `select()`, `where()`, `orWhere()`, `whereIn()`, `whereNull()`, `whereNotNull()`, `orderBy()`, `limit()`, `offset()`, `toSql()`, `get()`, `first()`, `count()`, `exists()`, `paginate()`, `insert()`, `update()`, dan `delete()` (beserta proteksi identifier, operator allowlist, dan larangan `update`/`delete` tanpa `WHERE`).
- **Schema & Migrasi (`modules/database/Migrator.php`):** `DatabaseSchemaCreate()`, `DatabaseSchemaDrop()`, `DatabaseSchemaHasTable()`, `DatabaseMigrate()`, `DatabaseMigrateRollback()`, dan `DatabaseMigrationStatus()` untuk SQLite dan MySQL dengan pelacakan batch di tabel `denova_migrations`.
- **Manifest Ekstensi Komunitas (`denova-module.json`):** `ModuleManager` kini memprioritaskan `denova-module.json` di atas `module.json`, mendukung custom `entry` aman (anti path traversal), pengecekan versi minimum `denova` (`>=`, `>`, `^`), auto-load dependensi `requires` dengan deteksi circular dependency, serta method `info()`.
- **CLI Enhancements:** menambahkan perintah `module:info <name>`, badge `[ext]`/`[mod]` pada `module:list`, dan flag `--extension` pada `make:module`.
- **Dokumentasi Web Interaktif (`site/`):** situs dokumentasi responsif dengan pencarian cepat, mode gelap/terang, diagram lifecycle interaktif, filter modul, dan sandbox Query Builder SQL live.
- **GitHub Actions & Pages:** memperbarui `actions/checkout` ke `v7` (runtime Node.js 24) dengan `permissions: contents: read`, serta menambahkan `.github/workflows/pages.yml` untuk deployment otomatis GitHub Pages.
- **Automated Tests:** menambahkan `tests/modules/database_extensions_test.php`.

### Changed
- Menyelaraskan `Application::VERSION` dan `modules/database/module.json` ke `0.3.0`.

## [0.2.0] - 2026-12-26 (Experimental)

### Added
- **Modul `middleware`:** `SecurityHeadersMiddleware()`, `RequestLoggerMiddleware()`, `CsrfMiddleware()`, dan `RequireJsonMiddleware()`.
- **Modul `notification`:** `NotificationConfigure()`, `Notify()`, `GetNotifications()`, `MarkNotificationRead()`, `NotificationCount()`, dan `ClearNotifications()` (`in_app`, `log`, `email`).
- **Contoh REST API (`examples/rest-api/`):** Tasks JSON API murni dengan paginasi, caching + invalidasi otomatis, validasi server-side, security headers, CORS, dan rate limiting.
- **Automated Tests:** menambahkan `tests/modules/middleware_notification_test.php`.
- **README Badges:** menambahkan badge GitHub Actions CI, lisensi MIT, dan versi PHP.

### Changed
- Menyelaraskan `Application::VERSION` ke `0.2.0`.

## [0.1.1] - 2026-12-26 (Experimental)

### Added
- **Modul `cache`:** JSON-safe file & memory cache dengan TTL expiration, SHA-256 hashed filenames, dan `CacheRemember()`.
- **Modul `api`:** `ApiSuccess()`, `ApiError()`, `ApiPaginate()`, `ApiCorsMiddleware()`, dan `ApiRateLimitMiddleware()`.
- **Modul `email`:** `EmailConfigure()` dan `SendEmail()` dengan driver `log` (default) & `mail`, serta blokir *CRLF header injection*.
- **CLI Generators:** menambahkan `make:controller <Name>` dan `make:auth` di `cli/denova`.
- **Automated Tests:** menambahkan `tests/modules/ecosystem_test.php`.

## [0.1.0] - 2026-12-26 (Experimental)

### Added
- **DENOVA Core (`core/`):** `Application`, `Config`, `Router`, `Request`, `Response`, `ModuleManager`, `Logger`, `ErrorHandler`, `HttpException`, dan `View`.
- **Public API (`denova.php`):** `DenovaApp`, `DenovaReset`, `DenovaConfig`, `UseModule`, `HasModule`, `GetModules`, `OnWebStart`, `OnWebReady`, `OnRequest`, `OnRouteNotFound`, `OnError`, `OnWebShutdown`, `CreateRoute`, `UseMiddleware`, `ShowPage`, `Redirect`, `JsonResponse`, `SendResponse`, `Abort`, `Escape`, `ShowAlert`, `GetAlerts`, `HasAlerts`, `CsrfToken`, `CsrfField`, `VerifyCsrf`, `DenovaLog`, dan `RunWeb`.
- **Starter Modules (`modules/`):** `ui`, `validation`, `session`, `database` (PDO SQLite/MySQL dengan prepared statements), `authentication` (register/login/logout + `password_hash`/`password_verify` + middleware), dan `upload` (validasi MIME asli via `finfo`, allowlist ekstensi, nama file acak).
- **CLI (`cli/denova`):** `create`, `serve`, `make:page`, `make:module`, `module:list`, `version`, dan `help`.
- **Example App (`examples/basic/`):** demo CRUD Catatan dengan SQLite, validasi server-side, proteksi CSRF, flash alerts, komponen UI, dan endpoint `/api/status`.
- **Automated Test Suite (`tests/run.php`):** unit dan integration tests tanpa dependency eksternal.
- **Dokumentasi & Open Source:** `README.md`, `LICENSE` (MIT), `CONTRIBUTING.md`, `CODE_OF_CONDUCT.md`, `SECURITY.md`, `docs/*`, dan `.github/*`.
