<section class="card" style="max-width: 480px; margin: 1.5rem auto;">
    <h1>Daftar Akun</h1>
    <form method="post" action="/register">
        <?= CsrfField() ?>
        <div class="form-group">
            <label for="name">Nama</label>
            <input type="text" id="name" name="name" value="<?= Escape($old['name'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= Escape($old['email'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Password (min. 8 karakter)</label>
            <input type="password" id="password" name="password" minlength="8" required>
        </div>
        <button class="btn" type="submit">Buat Akun</button>
        <a class="btn btn-outline" href="/login">Sudah punya akun?</a>
    </form>
</section>
