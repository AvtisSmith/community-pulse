<?php use AstraCommunity\Http; ?>

<section class="card narrow stack">
    <h1>Регистрация</h1>
    <?php if (isset($error)): ?>
        <p class="error" role="alert"><?= Http::e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/register" class="stack">
        <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
        <label class="field">
            <span>Имя в сообществе</span>
            <input name="display_name" autocomplete="nickname" minlength="2" maxlength="80"
                   value="<?= Http::e($name ?? '') ?>" required>
        </label>
        <label class="field">
            <span>Электронная почта</span>
            <input name="email" type="email" autocomplete="email" maxlength="254"
                   value="<?= Http::e($email ?? '') ?>" required>
        </label>
        <label class="field">
            <span>Пароль</span>
            <input name="password" type="password" autocomplete="new-password"
                   minlength="12" maxlength="72" aria-describedby="password-length" required>
            <small id="password-length">От 12 символов и до 72 байт.</small>
        </label>
        <div class="actions">
            <button type="submit">Создать учётную запись</button>
        </div>
    </form>
    <p class="muted">Уже зарегистрированы? <a href="/login">Войти</a>.</p>
</section>
