<section class="card">
    <h1>Tentang DENOVA</h1>
    <p>
        DENOVA v<strong><?= Escape($version ?? '0.1.0') ?></strong> (experimental) adalah fondasi ekosistem
        pengembangan web yang memprioritaskan kesederhanaan pemanggilan fungsi, konsistensi API, modularitas,
        dan keamanan secara default.
    </p>
    <h2>Modul yang Sedang Aktif</h2>
    <ul>
        <?php foreach (($modules ?? []) as $mod): ?>
            <li>
                <strong><?= Escape($mod['name']) ?></strong>
                (v<?= Escape($mod['metadata']['version'] ?? '0.1.0') ?>)
                — <?= Escape($mod['metadata']['description'] ?? '') ?>
            </li>
        <?php endforeach; ?>
    </ul>
    <p style="margin-top: 1rem;">
        Cek endpoint JSON: <a href="/api/status" style="color: #38bdf8;">/api/status</a>
    </p>
</section>
