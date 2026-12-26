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
7. **Secrets & Database lokal:** Jangan commit file `.env`, `*.sqlite`, atau `*.log` ke Git.
8. **Web Server:** Di Nginx/Apache, arahkan document root ke folder aplikasi dan blokir akses publik ke direktori `storage/`, `modules/`, `core/`, dan file `.sqlite` / `.log`.
