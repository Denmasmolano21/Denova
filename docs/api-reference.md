# Referensi API DENOVA (`v0.1.0`)

Setiap fungsi publik DENOVA didokumentasikan dengan deskripsi, parameter, nilai balik, error yang mungkin muncul, dan contoh penggunaan.

> **Catatan tentang `DenovaLog()`:** PHP memiliki fungsi matematika bawaan bernama `log()`. Karena nama fungsi PHP bersifat case-insensitive, fungsi pencatatan log diberi nama `DenovaLog()` agar tidak bentrok dengan runtime PHP.

---

## Core & Konfigurasi

### `DenovaApp(?Application $instance = null): Application`
- **Deskripsi:** Mengakses atau mengganti instance `Denova\Core\Application` aktif untuk kontrol tingkat rendah.
- **Parameter:** `$instance` (opsional) — instance `Application` pengganti.
- **Return:** `Denova\Core\Application`.
- **Contoh:**
  ```php
  $app = DenovaApp();
  ```

### `DenovaReset(array $config = [], ?string $basePath = null): Application`
- **Deskripsi:** Mereset instance aplikasi aktif ke state baru (berguna untuk pengujian otomatis).
- **Parameter:** `$config` (array), `$basePath` (?string).
- **Return:** `Denova\Core\Application` baru.

### `DenovaConfig(string|array $key, mixed $value = null): mixed`
- **Deskripsi:** Membaca atau mengubah konfigurasi dengan notasi titik (*dot notation*), atau menggabungkan array konfigurasi.
- **Parameter:** `$key` (string dot-notation atau array), `$value` (nilai baru jika menulis).
- **Return:** Nilai konfigurasi saat membaca, nilai baru saat menulis, atau seluruh array saat merge.
- **Contoh:**
  ```php
  DenovaConfig('app.debug', false);
  $name = DenovaConfig('app.name');
  ```

---

## Modul

### `UseModule(string $nameOrPath): array`
- **Deskripsi:** Memuat modul berdasarkan nama (dari folder `modules/`) atau path file eksplisit.
- **Parameter:** `$nameOrPath` (string).
- **Return:** Metadata modul `['name', 'path', 'metadata', 'loaded']`.
- **Error:** `RuntimeException` jika nama tidak valid atau modul tidak ditemukan.
- **Contoh:**
  ```php
  UseModule('database');
  UseModule('ui');
  ```

### `HasModule(string $name): bool`
- **Deskripsi:** Memeriksa apakah suatu modul sudah dimuat.

### `GetModules(): array`
- **Deskripsi:** Mengembalikan daftar seluruh modul yang sedang aktif.

---

## Callbacks & Lifecycle

Lihat [callbacks.md](callbacks.md) untuk urutan eksekusi lengkap.

- `OnWebStart(callable $callback): void`
- `OnWebReady(callable $callback): void`
- `OnRequest(callable $callback): void`
- `OnRouteNotFound(callable $callback): void`
- `OnError(callable $callback): void`
- `OnWebShutdown(callable $callback): void`

---

## Routing & Middleware

### `CreateRoute(string $method, string $path, callable $handler, array $middlewares = []): void`
- **Deskripsi:** Mendaftarkan route HTTP. Mendukung parameter dinamis seperti `/notes/{id}`.
- **Parameter:**
  - `$method`: `GET`, `POST`, `PUT`, `PATCH`, `DELETE`, `OPTIONS`, `HEAD`, atau `ANY`.
  - `$path`: pola URL (contoh: `/`, `/users/{id}`).
  - `$handler`: callable yang menerima `Denova\Core\Request`.
  - `$middlewares`: opsional, array callable `function (Request $req, callable $next): Response`.
- **Error:** `InvalidArgumentException` jika metode HTTP tidak didukung.
- **Contoh:**
  ```php
  CreateRoute('GET', '/notes/{id}', function ($request): void {
      JsonResponse(['id' => $request->param('id')]);
  });
  ```

### `UseMiddleware(callable $middleware): void`
- **Deskripsi:** Menambahkan middleware global yang berjalan sebelum handler setiap route yang cocok.

---

## View, Response & Redirect

### `ShowPage(string $page, array $data = [], int $status = 200, ?string $layout = null): Response`
- **Deskripsi:** Merender template PHP dari `app.pages_path` (dengan layout opsional) dan menyimpannya sebagai response.
- **Parameter:** `$page` (nama file tanpa/dengan `.php`), `$data` (array variabel view), `$status` (int HTTP status), `$layout` (?string override layout default).
- **Return:** `Denova\Core\Response`.
- **Error:** `RuntimeException` jika nama halaman mengandung `..`, karakter NUL, atau file tidak ditemukan.
- **Contoh:**
  ```php
  ShowPage('home', ['title' => 'Beranda']);
  ```

### `Redirect(string $url, int $status = 302, bool $allowExternal = false): Response`
- **Deskripsi:** Mengarahkan pengguna ke URL tujuan secara aman. Menolak injeksi CRLF, skema berbahaya, dan redirect eksternal kecuali `$allowExternal = true` (atau `app.allow_external_redirects = true`).
- **Parameter:** `$url` (string), `$status` (int `300..399`), `$allowExternal` (bool).
- **Return:** `Denova\Core\Response`.
- **Error:** `InvalidArgumentException` jika URL atau status tidak valid / redirect eksternal diblokir.
- **Contoh:**
  ```php
  return Redirect('/dashboard');
  ```
  > Gunakan `return Redirect(...)` apabila masih ada baris kode setelahnya di dalam handler.

### `JsonResponse(mixed $data, int $status = 200, array $headers = []): Response`
- **Deskripsi:** Mengirim response JSON UTF-8 dengan `Content-Type: application/json; charset=UTF-8`.
- **Error:** `JsonException` jika data gagal di-encode menjadi JSON.

### `SendResponse(string $body, int $status = 200, array $headers = []): Response`
- **Deskripsi:** Mengirim response teks biasa (`text/plain; charset=UTF-8`).

### `Abort(int $statusCode, string $message = ''): never`
- **Deskripsi:** Menghentikan eksekusi request dengan melempar `HttpException` berstatus HTTP tertentu.

### `Escape(mixed $value): string`
- **Deskripsi:** Melakukan escaping HTML (`ENT_QUOTES | ENT_SUBSTITUTE`, `UTF-8`) untuk mencegah XSS.

---

## Alert & Notifikasi

### `ShowAlert(string $message, string $type = 'info'): void`
- **Deskripsi:** Menambahkan notifikasi flash (`info`, `success`, `warning`, `error`). Disimpan ke `$_SESSION` apabila modul `session` aktif, atau antrean memori aplikasi.
- **Error:** `InvalidArgumentException` jika `$type` tidak valid.

### `GetAlerts(bool $clear = true): array`
- **Deskripsi:** Mengambil seluruh alert yang tersimpan dan mengosongkannya secara default.

### `HasAlerts(): bool`
- **Deskripsi:** Mengembalikan `true` jika ada alert yang menunggu ditampilkan.

---

## Keamanan (CSRF)

- `CsrfToken(): string` — menghasilkan atau mengambil token CSRF acak kriptografis (64 karakter hex).
- `CsrfField(string $fieldName = '_csrf'): string` — merender tag `<input type="hidden">`.
- `VerifyCsrf(?string $token): bool` — memverifikasi token menggunakan `hash_equals()`.

---

## Logging & Runtime

### `DenovaLog(string $message, string $level = 'INFO', array $context = []): void`
- **Deskripsi:** Mencatat log terstruktur dengan timestamp UTC (`DEBUG`, `INFO`, `WARNING`, `ERROR`) ke memori dan/atau `app.log_file`.
- **Error:** `InvalidArgumentException` jika level tidak valid.

### `RunWeb(?Request $request = null): Response`
- **Deskripsi:** Mendaftarkan `ErrorHandler`, menjalankan lifecycle request, dan mengirim HTTP response ke klien.

---

## Fungsi Modul Bawaan

Lihat [modules.md](modules.md) untuk dokumentasi `ui`, `validation`, `session`, dan `database`.
