# Modul DENOVA

Modul memperluas kemampuan DENOVA tanpa membebani `core/`.

## Modul Bawaan (`v0.1.0`)

### 1. `ui` (`UseModule('ui')`)
- `RenderAlerts(bool $clear = true): string` — merender alert dari `ShowAlert()` dengan escaping HTML otomatis.
- `RenderComponent(string $name, array $props = []): string` — merender komponen dari `<base_path>/components/`.
- `HtmlAttrs(array $attributes): string` — menyusun atribut HTML dengan escaping aman.

### 2. `validation` (`UseModule('validation')`)
- `Validate(array $input, array $rules): array`
  - Return: `['valid' => bool, 'errors' => array<string, string[]>, 'data' => array<string, mixed>]`.
  - Aturan yang didukung: `required`, `string`, `integer`, `numeric`, `boolean`, `email`, `url`, `min:<n>`, `max:<n>`, `in:a,b,c`, `regex:<pattern>`.

### 3. `session` (`UseModule('session')`)
- `SessionStart(array $options = []): bool` — default aman: `use_strict_mode=1`, `use_only_cookies=1`, `cookie_httponly=true`, `cookie_samesite=Lax`, `cookie_secure` mengikuti HTTPS.
- `SessionSet()`, `SessionGet()`, `SessionHas()`, `SessionDelete()`
- `SessionFlash()`, `SessionGetFlash()`
- `SessionRegenerate()`, `SessionDestroy()`, `SessionStatus()`

### 4. `database` (`UseModule('database')`)
- Menggunakan **PDO** dengan `ERRMODE_EXCEPTION`, `DEFAULT_FETCH_MODE => FETCH_ASSOC`, dan `ATTR_EMULATE_PREPARES => false`.
- `DatabaseConnect(array $config, string $connection = 'default'): PDO`
- `DatabaseExecute(string $sql, array $params = [], string $connection = 'default'): PDOStatement`
- `DatabaseGet(string $sql, array $params = [], string $connection = 'default'): ?array`
- `DatabaseGetAll(string $sql, array $params = [], string $connection = 'default'): array`
- `DatabaseInsert(string $table, array $data, string $connection = 'default'): string`
- `DatabaseUpdate(string $table, array $data, array $where, string $connection = 'default'): int` (menolak `$where` kosong)
- `DatabaseDelete(string $table, array $where, string $connection = 'default'): int` (menolak `$where` kosong)
- `DatabaseTransaction(callable $callback, string $connection = 'default'): mixed` (rollback otomatis saat error)
- **Query Builder (`v0.3.0`):** `DatabaseQuery(string $table, string $connection = 'default'): DenovaQueryBuilder` (`select`, `where`, `orWhere`, `whereIn`, `whereNull`, `whereNotNull`, `orderBy`, `limit`, `offset`, `toSql`, `get`, `first`, `count`, `exists`, `paginate`, `insert`, `update`, `delete`).
- **Schema & Migrasi (`v0.3.0`):** `DatabaseSchemaCreate()`, `DatabaseSchemaDrop()`, `DatabaseSchemaHasTable()`, `DatabaseMigrate()`, `DatabaseMigrateRollback()`, dan `DatabaseMigrationStatus()` (portabel SQLite & MySQL).

### 5. `authentication` (`UseModule('authentication')`)
Membutuhkan modul `database` dan `session`.
- `AuthConfigure(array $config): array` — konfigurasi nama tabel, kolom, koneksi, panjang minimum password (`min_password_length`), dan algoritma hashing.
- `AuthEnsureTable(?string $connection = null): void` — membuat tabel `users` default (SQLite/MySQL) jika belum ada.
- `AuthHashPassword(string $password): string` & `AuthVerifyPassword(string $password, string $hash): bool` — memakai `password_hash()` / `password_verify()` bawaan PHP.
- `AuthRegister(string $email, string $password, string $name = '', array $extra = []): array` — validasi email & password, cegah duplikasi, hash otomatis, dan kembalikan `['ok', 'error', 'user']` tanpa kolom password.
- `AuthAttempt(string $email, string $password): bool` — verifikasi password, *transparent rehash* bila diperlukan, dan rotasi ID session (`SessionRegenerate(true)`).
- `AuthCheck(): bool`, `AuthId(): int|string|null`, `AuthUser(): ?array`, `AuthLoginById(int|string $userId): void`, `AuthLogout(): void`.
- `AuthRequireMiddleware(string $redirectTo = '/login'): callable` — mengembalikan `401 JSON` untuk request API atau redirect + flash alert untuk browser.

### 6. `upload` (`UseModule('upload')`)
- `UploadConfigure(array $config): array` — mengatur `directory`, `max_bytes` (default 5 MB), `allowed_extensions`, `allowed_mimes`.
- `UploadValidate(array $file, array $options = []): array` — memeriksa error code PHP, ukuran maksimum, allowlist ekstensi + denylist ekstensi berbahaya (`php`, `phtml`, `phar`, `svg`, `html`, `js`, dll.), dan deteksi **MIME asli** lewat `finfo(FILEINFO_MIME_TYPE)`.
- `UploadStore(array $file, array $options = []): array` — memvalidasi lalu menyimpan file dengan nama acak kriptografis (`bin2hex(random_bytes(16)).ext`).
- `UploadDelete(string $filename, ?string $directory = null): bool` — menghapus file berdasarkan *basename* saja (memblokir path traversal).

### 7. `cache` (`UseModule('cache')`)
- Menggunakan JSON encoding (tanpa `serialize()`/`unserialize()`) dan nama file ter-hash SHA-256.
- `CacheConfigure(array $config): array` — pilih driver `'file'` atau `'memory'`, `directory`, `default_ttl`, dan `prefix`.
- `CacheSet(string $key, mixed $value, ?int $ttl = null): bool`
- `CacheGet(string $key, mixed $default = null): mixed`
- `CacheHas(string $key): bool`, `CacheDelete(string $key): bool`, `CacheClear(): int`
- `CacheRemember(string $key, ?int $ttl, callable $callback): mixed`

### 8. `api` (`UseModule('api')`)
- `ApiSuccess(mixed $data = null, string $message = 'OK', int $status = 200, array $meta = []): Response`
- `ApiError(string $message, int $status = 400, array $errors = []): Response`
- `ApiPaginate(array $items, int $total, int $page = 1, int $perPage = 15, string $message = 'OK'): Response`
- `ApiCorsMiddleware(array $allowedOrigins = ['*'], ...): callable`
- `ApiRateLimitMiddleware(int $maxRequests = 60, int $windowSeconds = 60): callable` (mengembalikan `429 Too Many Requests` beserta header `Retry-After` dan `X-RateLimit-*`).

### 9. `email` (`UseModule('email')`)
- `EmailConfigure(array $config): array` — driver `'log'` (default aman untuk development) atau `'mail'`, `from_address`, `from_name`, `log_file`.
- `SendEmail(string $to, string $subject, string $body, array $headers = [], bool $isHtml = false): array` — memvalidasi format email dan memblokir *CRLF header injection*.

### 10. `middleware` (`UseModule('middleware')`)
- `SecurityHeadersMiddleware(array $overrides = []): callable` — menambahkan `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, dan `Strict-Transport-Security` (saat HTTPS).
- `RequestLoggerMiddleware(string $level = 'INFO'): callable` — mencatat metode, path, status HTTP, dan durasi request ke `DenovaLog()`.
- `CsrfMiddleware(string $fieldName = '_csrf', array $exceptPaths = []): callable` — memverifikasi token CSRF pada metode `POST`/`PUT`/`PATCH`/`DELETE`.
- `RequireJsonMiddleware(): callable` — menolak `POST`/`PUT`/`PATCH` tanpa `Content-Type: application/json` (`415`).

### 11. `notification` (`UseModule('notification')`)
- `NotificationConfigure(array $config): array`
- `Notify(string $recipient, string $title, string $message, string $type = 'info', ?array $channels = null, array $data = []): array` — channel yang didukung: `'in_app'`, `'log'`, dan `'email'` (memakai modul `email`).
- `GetNotifications(?string $recipient = null, bool $unreadOnly = false): array`
- `MarkNotificationRead(string $notificationId): bool`, `NotificationCount(?string $recipient = null, bool $unreadOnly = true): int`, `ClearNotifications(?string $recipient = null): int`.

## Membuat Modul Sendiri

Gunakan CLI:
```bash
php cli/denova make:module greeting
```

Struktur modul yang dibuat:
```text
modules/greeting/
├── module.json
└── module.php
```

Muat modul dengan:
```php
UseModule('greeting');
```

Jika file `module.php` mengembalikan sebuah callable (`return function (Application $app): void { ... };`), DENOVA akan memanggilnya saat modul dimuat agar modul dapat mendaftarkan callback atau middleware secara terstruktur.

## Paket Ekstensi Komunitas (`denova-module.json`)

Sejak `v0.3.0`, DENOVA memprioritaskan `denova-module.json` di atas `module.json` (tetap kompatibel mundur). Gunakan flag `--extension` pada CLI:

```bash
php cli/denova make:module payments --extension
php cli/denova module:info payments
```

Contoh `denova-module.json`:

```json
{
    "name": "payments",
    "version": "1.0.0",
    "description": "Integrasi pembayaran untuk DENOVA.",
    "author": "Komunitas DENOVA",
    "license": "MIT",
    "denova": ">=0.3.0",
    "entry": "src/bootstrap.php",
    "requires": ["database", "validation"],
    "tags": ["community", "payments"]
}
```

- `entry` divalidasi agar tetap berada di dalam direktori modul (mencegah path traversal).
- `denova` mendukung constraint versi minimum seperti `>=0.3.0`, `>0.2.0`, atau `^0.3.0`.
- `requires` memuat modul dependensi secara otomatis sebelum entry point dijalankan, lengkap dengan deteksi *circular dependency*.
