<?php

use AstraCommunity\Http;

$requestPath = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$isFeed = $requestPath === '/' || str_starts_with($requestPath, '/announcements');
?>
<!doctype html>
<html lang="ru">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Http::e($title) ?> · Пульс сообщества</title>
    <link rel="stylesheet" href="/assets/site.css">
</head>
<body>
    <a class="skip-link" href="#content">К содержанию</a>
    <header class="topbar">
        <div class="shell topbar-inner">
            <a class="brand" href="/"><span class="brand-mark" aria-hidden="true"></span>Пульс сообщества</a>
            <nav aria-label="Главная навигация">
                <a href="/announcements"<?= $isFeed ? ' aria-current="page"' : '' ?>>Анонсы</a>
                <?php if ($viewer === null): ?>
                    <a href="/login">Войти</a>
                    <a class="nav-accent" href="/register">Регистрация</a>
                <?php else: ?>
                    <a href="/account">Подписки</a>
                    <?php if ($viewer['role'] === 'moderator'): ?>
                        <a href="/moderator/announcements">Модерация</a>
                    <?php endif; ?>
                    <form method="post" action="/logout">
                        <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
                        <button class="nav-button" type="submit">Выйти</button>
                    </form>
                <?php endif; ?>
            </nav>
        </div>
    </header>
    <main id="content" class="shell main-content">
        <?php if (is_string($flash)): ?>
            <p class="notice" role="status"><?= Http::e($flash) ?></p>
        <?php endif; ?>
        <?= $content ?>
    </main>
    <footer class="site-footer">
        <div class="shell footer-inner">
            <p>Учебный проект сообщества Dota 2. Публикации подготовлены для демонстрации.</p>
            <a href="/health">Состояние сервера</a>
        </div>
    </footer>
</body>
</html>
