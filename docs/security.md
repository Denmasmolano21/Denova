# Panduan Keamanan & Deployment

## Checklist Produksi

1. **Matikan mode debug:**
   ```php
   DenovaConfig('app.env', 'production');
   DenovaConfig('app.debug', false);
   ```
   Saat `app.debug` bernilai `false`, `ErrorHandler` tidak membocorkan stack trace, nama file, atau pesan exception internal ke pengguna.
2. **Gunakan HTTPS** sehingga cookie session otomatis bertanda `Secure`.
3. **Database:** Selalu gunakan parameter binding (`?` atau `:param`). `DatabaseInsert()`, `DatabaseUpdate()`, dan `DatabaseDelete()` memvalidasi nama tabel/kolom dan mewajibkan kondisi `$where` non-kosong.
4. **Output HTML:** Selalu bungkus data pengguna dengan `Escape($value)` untuk mencegah XSS.
5. **Form POST/State-changing:** Sertakan `<?= CsrfField() ?>` di setiap form dan periksa dengan `VerifyCsrf($request->input('_csrf'))`.
6. **Redirect:** Biarkan `$allowExternal = false` secara default untuk mencegah celah *open redirect*.
7. **Secrets & Database lokal:** Jangan commit file `.env`, `*.sqlite`, atau `*.log` ke Git. Gunakan `LoadEnv(__DIR__ . '/.env')` dan `Env('KEY', 'default')` (salin dari `.env.example`).
8. **Web Server:** Di Nginx/Apache, arahkan document root ke folder aplikasi dan blokir akses publik ke direktori `storage/`, `modules/`, `core/`, `migrations/`, dan file `.env` / `.sqlite` / `.log`.

## Deployment

### Konfigurasi `.env` Produksi

```ini
APP_NAME="DENOVA Production"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
APP_ALLOW_EXTERNAL_REDIRECTS=false

DB_DRIVER=sqlite
DB_DATABASE=storage/app.sqlite
SESSION_SECURE=true
```

### Apache (`.htaccess`)

Aktifkan `mod_rewrite`, lalu letakkan file `.htaccess` berikut di root aplikasi:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On

    # Blokir direktori internal
    RewriteRule ^(storage|core|modules|migrations|controllers)(/|$) - [F,L,NC]

    # Blokir file sensitif (.env, sqlite, log, json konfigurasi)
    RewriteRule (^|/)\.env(\..*)?$ - [F,L,NC]
    RewriteRule \.(sqlite|sqlite-journal|log)$ - [F,L,NC]

    # Arahkan semua request non-file ke index.php
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteRule ^ index.php [QSA,L]
</IfModule>

Options -Indexes
```

### Nginx

```nginx
server {
    listen 80;
    server_name example.com;
    root /var/www/denova-app;
    index index.php;

    # Blokir akses ke file sensitif & direktori internal
    location ~ /\.(?!well-known) {
        deny all;
    }

    location ~* ^/(storage|core|modules|migrations|controllers)(/|$) {
        deny all;
    }

    location ~* \.(sqlite|sqlite-journal|log)$ {
        deny all;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
}
```

### Docker

```dockerfile
FROM php:8.4-cli-alpine

RUN apk add --no-cache sqlite-dev oniguruma-dev \
    && docker-php-ext-install pdo_sqlite mbstring

WORKDIR /app
COPY . /app

EXPOSE 8080
CMD ["php", "-S", "0.0.0.0:8080", "-t", "/app/examples/blog", "/app/examples/blog/index.php"]
```

Jalankan dengan:

```bash
docker build -t denova-app .
docker run -d -p 8080:8080 \
  -e APP_ENV=production \
  -e APP_DEBUG=false \
  -v $(pwd)/storage:/app/examples/blog/storage \
  denova-app
```

> Untuk trafik produksi tinggi, gunakan image `php:8.4-fpm-alpine` di belakang Nginx atau Caddy dengan HTTPS otomatis.

