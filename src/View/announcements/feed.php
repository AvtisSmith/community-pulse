<?php

use AstraCommunity\Announcements;
use AstraCommunity\Http;

$pageHref = static function (int $number) use ($category): string {
    $query = $category === '' ? [] : ['category' => $category];
    if ($number > 1) {
        $query['page'] = $number;
    }

    return '/announcements' . ($query === [] ? '' : '?' . http_build_query($query));
};
?>

<header class="page-heading hero">
    <h1>Анонсы Dota 2</h1>
    <p>Обновления, турниры и встречи игроков. «Пульс сообщества» — неофициальный учебный портал.</p>
    <div class="actions">
        <?php if (Http::user() === null): ?>
            <a class="button" href="/register">Зарегистрироваться</a>
        <?php else: ?>
            <a class="button" href="/account">Управлять подписками</a>
        <?php endif; ?>
    </div>
</header>

<div class="stack">
    <nav class="actions" aria-label="Категории анонсов">
        <a class="button<?= $category === '' ? '' : ' secondary' ?>" href="/announcements"<?= $category === '' ? ' aria-current="page"' : '' ?>>Все анонсы</a>
        <?php foreach ($categories as $item): ?>
            <?php $selected = $category === $item['slug']; ?>
            <a class="button<?= $selected ? '' : ' secondary' ?>" href="/announcements?category=<?= Http::e(rawurlencode($item['slug'])) ?>"<?= $selected ? ' aria-current="page"' : '' ?>><?= Http::e($item['name']) ?></a>
        <?php endforeach; ?>
    </nav>

    <?php if ($posts === []): ?>
        <section class="card">
            <h2>Публикаций пока нет</h2>
            <p class="muted">Анонсы появятся здесь после публикации модератором.</p>
        </section>
    <?php else: ?>
        <section class="grid" aria-label="Опубликованные анонсы">
            <?php foreach ($posts as $post): ?>
                <article class="card stack">
                    <div class="meta">
                        <span class="badge"><?= Http::e($post['category_name']) ?></span>
                        <time datetime="<?= Http::e(Announcements::isoTimestamp($post['published_at'])) ?>"><?= Http::e(substr($post['published_at'], 0, 10)) ?></time>
                    </div>
                    <h2><a href="/announcements/<?= Http::e($post['id']) ?>"><?= Http::e($post['title']) ?></a></h2>
                    <p><?= Http::e($post['excerpt']) ?><?= $post['has_more'] ? '…' : '' ?></p>
                </article>
            <?php endforeach; ?>
        </section>
    <?php endif; ?>

    <?php if ($page > 1 || $hasNext): ?>
        <nav class="actions" aria-label="Страницы ленты">
            <?php if ($page > 1): ?>
                <a class="button secondary" href="<?= Http::e($pageHref($page - 1)) ?>">Предыдущая</a>
            <?php endif; ?>
            <span class="muted">Страница <?= Http::e($page) ?></span>
            <?php if ($hasNext): ?>
                <a class="button secondary" href="<?= Http::e($pageHref($page + 1)) ?>">Следующая</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
</div>
