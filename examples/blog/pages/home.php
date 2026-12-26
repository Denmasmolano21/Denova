<section class="card">
    <h1 style="margin-top:0;">Artikel Terbaru</h1>
    <p class="muted">Contoh aplikasi nyata DENOVA v0.4.0 menggunakan <code>.env</code>, <code>CreateGroup()</code>, Controller Binding, <code>DatabaseMigrate()</code>, <code>leftJoin()</code>, dan ekstensi <code>slugger</code>.</p>
</section>

<?php if (empty($posts)): ?>
    <section class="card">
        <p class="muted">Belum ada artikel. <a href="/register" style="color:#5eead4;">Daftar</a> dan tulis artikel pertama Anda!</p>
    </section>
<?php else: ?>
    <?php foreach ($posts as $post): ?>
        <article class="card">
            <h2 style="margin:.1rem 0 .4rem;"><a href="/posts/<?= Escape($post['slug']) ?>" style="color:#5eead4;text-decoration:none;"><?= Escape($post['title']) ?></a></h2>
            <p class="muted" style="margin:0 0 .7rem;">
                Oleh <?= Escape($post['author_name'] ?? 'Anonim') ?> &middot; <code><?= Escape($post['slug']) ?></code>
            </p>
            <p style="margin:0;"><?= Escape(mb_strimwidth((string) $post['body'], 0, 180, '...')) ?></p>
        </article>
    <?php endforeach; ?>
<?php endif; ?>

<?php if (!empty($authors)): ?>
    <section class="card">
        <h3 style="margin-top:0;">Penulis Aktif (Query Builder <code>groupBy</code> + <code>having</code>)</h3>
        <ul>
            <?php foreach ($authors as $author): ?>
                <li><?= Escape($author['name']) ?> — <?= Escape($author['post_count']) ?> artikel</li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>
