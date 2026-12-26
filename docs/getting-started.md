# Memulai dengan DENOVA

Panduan singkat membuat dan menjalankan proyek pertama Anda dengan **DENOVA v0.1.0**.

## Persyaratan

- PHP `>= 8.2`
- Ekstensi `pdo_sqlite` (jika menggunakan contoh database SQLite)
- Ekstensi `mbstring`, `json`, `session` (umumnya sudah aktif di instalasi PHP standar)

## Cara 1: Jalankan Contoh Proyek

```bash
cd examples/basic
php ../../cli/denova serve 127.0.0.1:8080
```

Buka browser ke `http://127.0.0.1:8080`. Anda akan melihat demo aplikasi catatan lengkap dengan halaman beranda, validasi form, alert, proteksi CSRF, SQLite, dan endpoint JSON `/api/status`.

## Cara 2: Buat Proyek Baru dengan CLI

```bash
php cli/denova create website-saya
cd website-saya
php ../cli/denova serve 127.0.0.1:8080
```

Menambahkan halaman atau modul baru:

```bash
php ../cli/denova make:page profil
php ../cli/denova make:module greeting
php ../cli/denova module:list
```

## Proyek Minimal Tanpa CLI

Buat dua file: `index.php` dan `pages/home.php`.

`index.php`:
```php
<?php

declare(strict_types=1);

require_once __DIR__ . '/denova.php';

DenovaConfig([
    'app' => [
        'name' => 'Website Pertamaku',
        'base_path' => __DIR__,
        'pages_path' => __DIR__ . '/pages',
    ],
]);

OnWebStart(function (): void {
    DenovaLog('DENOVA website started');
});

CreateRoute('GET', '/', function (): void {
    ShowPage('home', ['nama' => 'Developer']);
});

RunWeb();
```

`pages/home.php`:
```php
<h1>Halo, <?= Escape($nama) ?>!</h1>
<p>Website pertama Anda berjalan dengan DENOVA.</p>
```

Jalankan dengan server bawaan PHP:
```bash
php -S 127.0.0.1:8080 index.php
```
