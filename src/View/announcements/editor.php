<?php

use AstraCommunity\Http;

$formUrl = '/moderator/announcements' . ($announcement === null ? '' : '/' . $announcement['id']);
?>

<header class="page-heading">
    <h1><?= Http::e($title) ?></h1>
    <?php if (($announcement['status'] ?? '') === 'scheduled'): ?>
        <p class="muted">Публикация запланирована на <?= Http::e(substr($announcement['scheduled_at'], 0, 16)) ?> UTC.</p>
    <?php endif; ?>
</header>

<form class="card stack" method="post" action="<?= Http::e($formUrl) ?>">
    <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
    <?php if ($announcement !== null): ?>
        <input type="hidden" name="version" value="<?= Http::e($announcement['updated_at']) ?>">
    <?php endif; ?>

    <?php if ($errors !== []): ?>
        <div class="notice error" role="alert">
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= Http::e($error) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <label class="field">
        <span>Заголовок</span>
        <input type="text" name="title" value="<?= Http::e($input['title']) ?>" maxlength="160" required>
    </label>

    <label class="field">
        <span>Категория</span>
        <select name="category_id" required>
            <option value="">Выберите категорию</option>
            <?php foreach ($categories as $category): ?>
                <option value="<?= Http::e($category['id']) ?>"<?= (string) $category['id'] === $input['category_id'] ? ' selected' : '' ?>><?= Http::e($category['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </label>

    <label class="field">
        <span>Текст анонса</span>
        <textarea name="body" rows="9" maxlength="10000" required><?= Http::e($input['body']) ?></textarea>
    </label>

    <div class="actions">
        <?php if ($announcement === null): ?>
            <button type="submit" class="button">Создать черновик</button>
        <?php else: ?>
            <button type="submit" class="button secondary" name="action" value="save">Сохранить изменения</button>
            <button type="submit" class="button" name="action" value="publish">Опубликовать сейчас</button>
        <?php endif; ?>
        <a class="button secondary" href="/moderator/announcements">К списку анонсов</a>
    </div>

    <?php if ($announcement !== null): ?>
        <label class="field">
            <span>Дата и время публикации по UTC</span>
            <input type="datetime-local" name="scheduled_at" value="<?= Http::e($input['scheduled_at']) ?>" aria-describedby="schedule-time-help">
            <small class="muted" id="schedule-time-help">Введите время в UTC. Для Москвы вычтите 3 часа.</small>
        </label>
        <div class="actions">
            <button type="submit" class="button secondary" name="action" value="schedule">Запланировать публикацию</button>
            <?php if ($announcement['status'] === 'scheduled'): ?>
                <button type="submit" class="button secondary" name="action" value="draft">Вернуть в черновики</button>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</form>
