<article class="card">
    <p class="muted" style="margin-top:0;"><a href="/" style="color:#5eead4;">&larr; Kembali ke Beranda</a></p>
    <h1 style="margin:.3rem 0;"><?= Escape($post['title']) ?></h1>
    <p class="muted">Oleh <?= Escape($post['author_name'] ?? 'Anonim') ?> &middot; Slug: <code><?= Escape($post['slug']) ?></code></p>
    <hr style="border:0;border-top:1px solid #334155;margin:1rem 0;">
    <div style="white-space:pre-line;"><?= Escape($post['body']) ?></div>
</article>
