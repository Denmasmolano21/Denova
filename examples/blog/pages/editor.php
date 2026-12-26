<section class="card">
    <h1 style="margin-top:0;">Tulis Artikel Baru</h1>
    <form method="post" action="/write">
        <?= CsrfField() ?>
        <div class="form-group">
            <label for="title">Judul Artikel</label>
            <input type="text" id="title" name="title" value="<?= Escape($old['title'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="body">Isi Artikel</label>
            <textarea id="body" name="body" rows="8" required><?= Escape($old['body'] ?? '') ?></textarea>
        </div>
        <button class="btn" type="submit">Publikasikan</button>
        <a class="btn btn-outline" href="/">Batal</a>
    </form>
</section>
