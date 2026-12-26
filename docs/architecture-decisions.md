# Catatan Keputusan Arsitektur (Tahap 0)

Dokumen ini mencatat keputusan awal untuk menjawab poin terbuka pada Bagian 16 `DENOVA_Project_Blueprint.md`. Seluruh keputusan ini bersifat iteratif selama fase `0.x.y`.

| Keputusan | Pilihan Awal (`v0.1.0`) | Alasan |
| --- | --- | --- |
| Bahasa implementasi | **PHP 8.2+ Native** | Kompleksitas rendah, dukungan hosting luas, zero external dependencies, dan cocok untuk prototipe blueprint. |
| Gaya API publik | **Kombinasi fungsi global + core OOP (`Denova\Core\*`)** | Pengalaman pemanggilan tetap sederhana (`CreateRoute()`, `ShowPage()`), sementara internalnya bersih, modular, dan mudah diuji. |
| Nama fungsi log | **`DenovaLog()`** | PHP memiliki fungsi matematika bawaan `log()` yang tidak dapat dideklarasikan ulang. |
| Alur `Redirect()` | Mengembalikan `Response` + set pending response (tanpa `exit()`) | Mencegah kontrol alur tersembunyi dan membuat unit/integration test berjalan bersih. |
| Sistem modul | `modules/<nama>/module.php` + `module.json` | Ringan, mudah dipahami, mendukung autoload opsional melalui callable return. |
| Database awal | **PDO (`sqlite` & `mysql`)** | Menggunakan ekstensi standar PHP yang matang dengan prepared statements default. |
| Lisensi | **MIT License** | Permisif dan mendorong adopsi luas di proyek pribadi maupun komersial. |
| Versioning | **Semantic Versioning (`0.1.0` experimental)** | Menjelaskan secara jujur bahwa API masih dapat berkembang menuju `1.0.0`. |
