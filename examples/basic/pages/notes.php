<section class="card">
    <h1>Tambah Catatan</h1>
    <form method="post" action="/notes">
        <?= CsrfField() ?>
        <div class="form-group">
            <label for="title">Judul</label>
            <input
                type="text"
                id="title"
                name="title"
                value="<?= Escape($old['title'] ?? '') ?>"
                placeholder="Contoh: Ide modul autentikasi"
                required
            >
            <?php foreach (($errors['title'] ?? []) as $err): ?>
                <div class="field-error"><?= Escape($err) ?></div>
            <?php endforeach; ?>
        </div>

        <div class="form-group">
            <label for="body">Isi Catatan</label>
            <textarea
                id="body"
                name="body"
                rows="4"
                placeholder="Tulis catatan Anda di sini..."
                required
            ><?= Escape($old['body'] ?? '') ?></textarea>
            <?php foreach (($errors['body'] ?? []) as $err): ?>
                <div class="field-error"><?= Escape($err) ?></div>
            <?php endforeach; ?>
        </div>

        <button class="btn" type="submit">Simpan Catatan</button>
    </form>
</section>

<section class="card">
    <h2>Daftar Catatan (<?= count($notes ?? []) ?>)</h2>
    <?php if (empty($notes)): ?>
        <p style="color: #94a3b8;">Belum ada catatan. Tambahkan catatan pertama Anda di atas.</p>
    <?php else: ?>
        <?php foreach ($notes as $note): ?>
            <article class="note-item">
                <div class="note-head">
                    <div>
                        <h3><?= Escape($note['title']) ?></h3>
                        <div class="note-meta">ID #<?= Escape($note['id']) ?> · <?= Escape($note['created_at']) ?> UTC</div>
                    </div>
                    <form method="post" action="/notes/<?= Escape($note['id']) ?>/delete">
                        <?= CsrfField() ?>
                        <button class="btn btn-danger" type="submit">Hapus</button>
                    </form>
                </div>
                <p style="margin: .75rem 0 0;"><?= nl2br(Escape($note['body'])) ?></p>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
