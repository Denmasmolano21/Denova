# Lifecycle & Callbacks DENOVA

DENOVA mengeksekusi callback pada titik-titik siklus aplikasi yang terdokumentasi dan dapat diprediksi.

## Urutan Eksekusi

1. **`OnWebStart()`** — dipanggil sekali saat aplikasi melakukan bootstrap (setelah konfigurasi disinkronkan).
2. **`OnWebReady()`** — dipanggil sekali tepat sebelum request pertama di-dispatch.
3. **`OnRequest($request)`** — dipanggil pada setiap request masuk. Jika callback mengembalikan `Response` (atau memanggil `ShowPage()` / `Redirect()` / `JsonResponse()`), eksekusi langsung dihentikan dan response tersebut dikirim.
4. **Routing & Middleware** — route dicocokkan; middleware global dan middleware route dijalankan berurutan.
5. **Handler Route** atau **`OnRouteNotFound($request)`** — jika tidak ada route cocok, `OnRouteNotFound` dipanggil (default status `404`).
6. **`OnError($throwable, $request)`** — dipanggil apabila terjadi exception/error tak tertangani. Jika callback mengembalikan `Response`, response tersebut digunakan.
7. **`OnWebShutdown($request, $response)`** — dipanggil setelah response selesai dibentuk, sebelum dikembalikan/dikirim.

## Contoh

```php
OnWebStart(function (): void {
    DenovaLog('Aplikasi dimulai');
});

OnRouteNotFound(function ($request): void {
    ShowPage('not_found', ['path' => $request->path], 404);
});

OnError(function (\Throwable $e, $request): void {
    DenovaLog('Terjadi error: ' . $e->getMessage(), 'ERROR');
});
```
