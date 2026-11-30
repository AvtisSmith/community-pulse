<?php use AstraCommunity\Http; ?>

<section class="card narrow stack">
    <h1>Вход</h1>
    <?php if (isset($error)): ?>
        <p class="error" role="alert"><?= Http::e($error) ?></p>
    <?php endif; ?>
    <form method="post" action="/login" class="stack">
        <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
        <label class="field">
            <span>Электронная почта</span>
            <input name="email" type="email" autocomplete="username" maxlength="254"
                   value="<?= Http::e($email ?? '') ?>" required>
        </label>
        <label class="field">
            <span>Пароль</span>
            <input name="password" type="password" autocomplete="current-password" maxlength="72" required>
        </label>
        <div class="actions">
            <button type="submit">Войти</button>
        </div>
    </form>
    <p class="muted">Первый раз здесь? <a href="/register">Зарегистрироваться</a>.</p>
</section>
