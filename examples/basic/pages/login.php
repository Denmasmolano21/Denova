<section class="card" style="max-width: 480px; margin: 1.5rem auto;">
    <h1>Masuk</h1>
    <form method="post" action="/login">
        <?= CsrfField() ?>
        <div class="form-group">
            <label for="email">Email</label>
            <input type="email" id="email" name="email" value="<?= Escape($old['email'] ?? '') ?>" required>
        </div>
        <div class="form-group">
            <label for="password">Password</label>
            <input type="password" id="password" name="password" required>
        </div>
        <button class="btn" type="submit">Masuk</button>
        <a class="btn btn-outline" href="/register">Daftar Akun</a>
    </form>
</section>
