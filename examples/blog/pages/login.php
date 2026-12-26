<section class="card" style="max-width:460px;margin:1rem auto;">
    <h1 style="margin-top:0;">Masuk</h1>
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
    </form>
</section>
