# Panduan Kontribusi DENOVA

Terima kasih telah tertarik berkontribusi pada **DENOVA**!

## Alur Kontribusi

1. Buka **Issue** terlebih dahulu untuk mendiskusikan bug atau usulan fitur baru.
2. Fork repository ini dan buat branch baru dari branch utama (`feat/...`, `fix/...`, `docs/...`).
3. Ikuti standar kode yang sudah ada:
   - Gunakan `declare(strict_types=1);` di setiap file PHP.
   - Beri type hint yang jelas pada parameter dan return value.
   - Setiap fungsi publik baru wajib disertai dokumentasi di `docs/api-reference.md`.
   - Jangan menelan error secara diam-diam (`catch` kosong).
4. Tambahkan atau perbarui pengujian di folder `tests/`.
5. Pastikan seluruh test lulus:
   ```bash
   php tests/run.php
   ```
6. Kirim **Pull Request** dengan deskripsi jelas mengenai perubahan dan alasan perubahan.

## Standar Keamanan

- Jangan pernah mengirim secret, token, password, atau kredensial ke repository.
- Selalu gunakan prepared statements untuk query database dan `Escape()` untuk output HTML.
- Untuk kerentanan keamanan, ikuti panduan di [SECURITY.md](SECURITY.md).
