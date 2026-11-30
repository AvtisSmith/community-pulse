<?php

use AstraCommunity\Announcements;
use AstraCommunity\Http;

$statusNames = ['draft' => 'Черновик', 'scheduled' => 'Запланирован', 'published' => 'Опубликован'];
?>

<header class="page-heading">
    <h1>Управление анонсами</h1>
    <div class="actions">
        <a class="button" href="/moderator/announcements/new">Новый анонс</a>
        <a class="button secondary" href="/announcements">Публичная лента</a>
    </div>
</header>

<?php if ($posts === []): ?>
    <section class="card">
        <h2>На этой странице пока нет анонсов</h2>
    </section>
<?php else: ?>
    <div class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th scope="col">Анонс</th>
                    <th scope="col">Категория</th>
                    <th scope="col">Статус</th>
                    <th scope="col">Публикация, UTC</th>
                    <th scope="col">Действия</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($posts as $post): ?>
                    <?php $date = $post['published_at'] ?? $post['scheduled_at']; ?>
                    <tr>
                        <th scope="row"><?= Http::e($post['title']) ?></th>
                        <td><?= Http::e($post['category_name']) ?></td>
                        <td><span class="badge"><?= Http::e($statusNames[$post['status']]) ?></span></td>
                        <td>
                            <?php if ($date !== null): ?>
                                <time datetime="<?= Http::e(Announcements::isoTimestamp($date)) ?>"><?= Http::e(substr($date, 0, 16)) ?></time>
                            <?php else: ?>
                                <span class="muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="actions">
                                <?php if ($post['status'] === 'published'): ?>
                                    <a href="/announcements/<?= Http::e($post['id']) ?>">Открыть</a>
                                    <a href="/moderator/campaigns/<?= Http::e($post['id']) ?>">Рассылка</a>
                                <?php else: ?>
                                    <a href="/moderator/announcements/<?= Http::e($post['id']) ?>/edit">Редактировать</a>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>

<?php if ($page > 1 || $hasNext): ?>
    <nav class="actions" aria-label="Страницы списка анонсов">
        <?php if ($page > 1): ?>
            <a class="button secondary" href="/moderator/announcements?page=<?= Http::e($page - 1) ?>">Предыдущая</a>
        <?php endif; ?>
        <span class="muted">Страница <?= Http::e($page) ?></span>
        <?php if ($hasNext): ?>
            <a class="button secondary" href="/moderator/announcements?page=<?= Http::e($page + 1) ?>">Следующая</a>
        <?php endif; ?>
    </nav>
<?php endif; ?>
