# DENOVA Mini Blog Showcase (v0.4.0)

Contoh aplikasi nyata yang menggabungkan fitur utama DENOVA:

- **`.env` Loader** (`LoadEnv()`, `Env()`) — salin `.env.example` menjadi `.env`.
- **Migrasi Database** (`DatabaseMigrate()`) — membuat tabel `posts` secara otomatis saat startup.
- **Autentikasi & CSRF** (`AuthRegister()`, `AuthAttempt()`, `AuthRequireMiddleware()`, `CsrfField()`).
- **Route Groups & Controller Binding** — `CreateGroup('/api', [ApiCorsMiddleware()], ...)` dengan `[PostController::class, 'index']`, `'show'`, dan `'authors'`.
- **Query Builder Joins & Aggregations** — `leftJoin()`, `groupBy()`, dan `having()` untuk menampilkan nama penulis dan statistik penulis aktif.
- **Ekstensi Komunitas** — `slugger` melalui `denova-module.json` (`SluggerMake()`).

## Menjalankan

```bash
cd examples/blog
cp .env.example .env
php ../../cli/denova serve 127.0.0.1:8083
```

Buka `http://127.0.0.1:8083`, lalu coba endpoint API:

- `GET /api/posts`
- `GET /api/posts/{slug}`
- `GET /api/authors?min_posts=1`
