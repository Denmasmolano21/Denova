# Changelog

Semua perubahan penting pada proyek **DENOVA** dicatat di dokumen ini.
Proyek mengikuti [Semantic Versioning](https://semver.org/).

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
