<section class="card hero">
    <h1>Build the Web, Your Way.</h1>
    <p>
        Selamat datang di demonstrasi awal <strong>DENOVA</strong> — ekosistem pengembangan web
        modular dengan API sederhana, konsisten, dan aman secara default.
    </p>

    <div class="stats">
        <?= RenderComponent('stat_card', ['value' => $noteCount ?? 0, 'label' => 'Catatan Tersimpan']) ?>
        <?= RenderComponent('stat_card', ['value' => $moduleCount ?? 0, 'label' => 'Modul Aktif']) ?>
        <?= RenderComponent('stat_card', ['value' => $routeCount ?? 0, 'label' => 'Route Terdaftar']) ?>
    </div>

    <div>
        <a class="btn" href="/notes">Coba Demo Catatan</a>
        <a class="btn btn-outline" href="/about">Lihat Modul &amp; Info</a>
    </div>
</section>

<section class="card">
    <h2>Contoh Pengalaman API</h2>
    <pre><code>&lt;?php
require_once "denova.php";

OnWebStart(function () {
    DenovaLog("DENOVA website started");
});

CreateRoute("GET", "/", function () {
    ShowPage("home", ["title" =&gt; "Beranda"]);
});

RunWeb();</code></pre>
</section>
