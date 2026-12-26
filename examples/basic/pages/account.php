<section class="card">
    <div class="note-head">
        <div>
            <h1>Halo, <?= Escape($user['name'] !== '' ? $user['name'] : $user['email']) ?></h1>
            <p class="note-meta">Email: <?= Escape($user['email']) ?> · Bergabung: <?= Escape($user['created_at']) ?> UTC</p>
        </div>
        <form method="post" action="/logout">
            <?= CsrfField() ?>
            <button class="btn btn-outline" type="submit">Keluar</button>
        </form>
    </div>
</section>

<section class="card">
    <h2>Upload File Aman</h2>
    <p class="note-meta" style="margin-top: -.25rem; margin-bottom: 1rem;">
        Maks. 2 MB · Ekstensi diizinkan: <code>jpg, jpeg, png, gif, webp, pdf, txt</code> (MIME diverifikasi di server).
    </p>
    <form method="post" action="/account/upload" enctype="multipart/form-data">
        <?= CsrfField() ?>
        <div class="form-group">
            <label for="document">Pilih File</label>
            <input type="file" id="document" name="document" required>
        </div>
        <button class="btn" type="submit">Unggah File</button>
    </form>
</section>

<section class="card">
    <h2>File Tersimpan (<?= count($files ?? []) ?>)</h2>
    <?php if (empty($files)): ?>
        <p class="note-meta">Belum ada file yang diunggah.</p>
    <?php else: ?>
        <?php foreach ($files as $file): ?>
            <article class="note-item">
                <div class="note-head">
                    <div>
                        <h3><?= Escape($file['original_name']) ?></h3>
                        <div class="note-meta">
                            <?= Escape($file['mime']) ?> · <?= Escape(number_format((int) $file['size'] / 1024, 1)) ?> KB ·
                            <code><?= Escape($file['filename']) ?></code>
                        </div>
                    </div>
                    <form method="post" action="/account/uploads/<?= Escape($file['id']) ?>/delete">
                        <?= CsrfField() ?>
                        <button class="btn btn-danger" type="submit">Hapus</button>
                    </form>
                </div>
            </article>
        <?php endforeach; ?>
    <?php endif; ?>
</section>
