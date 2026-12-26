<p align="center">
  <img src="assets/denova-logo-wordmark.svg" alt="DENOVA — Build the Web, Your Way." width="340">
</p>

<p align="center">
  <a href="https://github.com/Denmasmolano21/Denova/actions/workflows/ci.yml"><img src="https://github.com/Denmasmolano21/Denova/actions/workflows/ci.yml/badge.svg" alt="DENOVA CI"></a>
  <a href="https://denmasmolano21.github.io/Denova/"><img src="https://img.shields.io/badge/Docs-GitHub%20Pages-0f766e.svg" alt="Docs"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/License-MIT-38bdf8.svg" alt="License: MIT"></a>
  <a href="https://www.php.net/"><img src="https://img.shields.io/badge/PHP-%3E%3D8.2-777bb4.svg" alt="PHP Version"></a>
</p>

> **Status:** Experimental (`v0.3.1`) — konsep dan API masih dapat berubah sebelum rilis stabil `1.0.0`.

DENOVA adalah ekosistem pengembangan web open source berbasis PHP yang dirancang agar developer dapat membangun website menggunakan fungsi yang mudah dipanggil, sistem modul yang konsisten, callback lifecycle yang jelas, dan keamanan yang aman secara default.

Inspirasi utamanya adalah kesederhanaan pengalaman menggunakan fungsi siap pakai di ekosistem Pawn/SA-MP — tanpa membuat bahasa pemrograman, compiler, atau virtual machine baru.

---

## Fitur v0.3.1

- **Zero runtime dependencies** — cukup `require_once "denova.php"` atau gunakan Composer PSR-4.
- **DENOVA Core (`core/`):** `Application`, `Config`, `Router`, `Request`, `Response`, `ModuleManager` (mendukung `denova-module.json` & `module.json`), `Logger`, `ErrorHandler`, `HttpException`, `View`.
- **Functional API (`denova.php`):** `OnWebStart()`, `OnWebReady()`, `OnRequest()`, `OnRouteNotFound()`, `OnError()`, `OnWebShutdown()`, `CreateRoute()`, `ShowPage()`, `Redirect()`, `JsonResponse()`, `ShowAlert()`, `Escape()`, `CsrfField()`, `VerifyCsrf()`, `DenovaLog()`, `RunWeb()`.
- **11 Starter Modules (`modules/`):**
  - `ui` — `RenderAlerts()`, `RenderComponent()`, `HtmlAttrs()`
  - `validation` — `Validate()` dengan aturan server-side terstruktur
  - `session` — `SessionStart()`, `SessionSet()`, `SessionGet()`, `SessionFlash()`, `SessionGetFlash()`, dll.
  - `database` — CRUD berparameter (`DatabaseGet()`, `DatabaseInsert()`, dll.), **fluent Query Builder** (`DatabaseQuery()`), dan **migrasi schema portabel SQLite/MySQL** (`DatabaseSchemaCreate()`, `DatabaseMigrate()`, `DatabaseMigrateRollback()`, `DatabaseMigrationStatus()`)
  - `authentication` — `AuthEnsureTable()`, `AuthRegister()`, `AuthAttempt()`, `AuthCheck()`, `AuthUser()`, `AuthLogout()`, `AuthRequireMiddleware()` (`password_hash`/`password_verify` + rotasi session)
  - `upload` — `UploadValidate()`, `UploadStore()`, `UploadDelete()` (inspeksi MIME asli via `finfo`, allowlist ekstensi, batas ukuran, nama file acak)
  - `cache` — `CacheSet()`, `CacheGet()`, `CacheHas()`, `CacheDelete()`, `CacheRemember()`, `CacheClear()` (file/memory JSON-safe dengan TTL)
  - `api` — `ApiSuccess()`, `ApiError()`, `ApiPaginate()`, `ApiCorsMiddleware()`, `ApiRateLimitMiddleware()`
  - `email` — `EmailConfigure()`, `SendEmail()` (driver `log`/`mail` dengan proteksi CRLF header injection)
  - `middleware` — `SecurityHeadersMiddleware()`, `RequestLoggerMiddleware()`, `CsrfMiddleware()`, `RequireJsonMiddleware()`
  - `notification` — `Notify()`, `GetNotifications()`, `MarkNotificationRead()`, `NotificationCount()`, `ClearNotifications()` (`in_app`, `log`, `email`)
- **CLI (`cli/denova`):** `create`, `serve`, `make:page`, `make:controller`, `make:module [--extension]`, `make:migration`, `make:auth`, `migrate`, `migrate:rollback`, `migrate:status`, `module:list`, `module:info`, `version`, `help`.
- **Dokumentasi Interaktif:** live di [denmasmolano21.github.io/Denova](https://denmasmolano21.github.io/Denova/) (sumber di `site/`), dilengkapi pencarian cepat, *dark/light mode*, **Query Builder SQL generator**, dan **`denova-module.json` manifest builder**.
- **Example Apps:**
  - `examples/basic/` — demo lengkap Notes + Auth + Secure Upload dengan SQLite, validasi, CSRF, dan flash alerts.
  - `examples/rest-api/` — REST API JSON murni untuk Tasks menggunakan `DatabaseSchemaCreate()`, `DatabaseQuery()->paginate()`, filter status, caching, validasi, security headers, CORS, dan rate limiting.
  - `examples/extension-demo/` — contoh ekstensi komunitas `slugger` berbasis `denova-module.json` dengan custom entry `src/bootstrap.php`.
- **Automated Tests (`tests/run.php`):** test runner tanpa dependency eksternal.

## Quick Start

Persyaratan: **PHP >= 8.2** (dengan ekstensi `pdo_sqlite` untuk contoh database SQLite).

### 1. Jalankan contoh aplikasi

```bash
# Aplikasi Web (Notes + Auth + Upload)
cd examples/basic
php ../../cli/denova serve 127.0.0.1:8080

# REST API murni (Tasks API)
cd examples/rest-api
php ../../cli/denova serve 127.0.0.1:8081
```

Buka `http://127.0.0.1:8080` di browser.

### 2. Contoh kode minimal

```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/denova.php';

OnWebStart(function (): void {
    DenovaLog('DENOVA website started');
});

CreateRoute('GET', '/', function (): void {
    ShowPage('home', ['title' => 'Beranda']);
});

CreateRoute('GET', '/hello/{name}', function ($request): void {
    JsonResponse([
        'message' => 'Halo, ' . ($request->param('name') ?? 'Developer'),
    ]);
});

RunWeb();
```

### 3. Jalankan automated tests

```bash
php tests/run.php
```

## Dokumentasi

- [Memulai & Proyek Pertama](docs/getting-started.md)
- [Referensi API Lengkap](docs/api-reference.md)
- [Lifecycle & Callbacks](docs/callbacks.md)
- [Modul Bawaan & Membuat Modul](docs/modules.md)
- [Struktur Folder](docs/folder-structure.md)
- [Keamanan & Deployment](docs/security.md)
- [Catatan Keputusan Arsitektur (Tahap 0)](docs/architecture-decisions.md)

## Open Source

- [Lisensi MIT](LICENSE)
- [Panduan Kontribusi](CONTRIBUTING.md)
- [Kode Etik Komunitas](CODE_OF_CONDUCT.md)
- [Kebijakan Keamanan](SECURITY.md)
- [Changelog](CHANGELOG.md)
