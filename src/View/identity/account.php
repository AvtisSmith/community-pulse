<?php use AstraCommunity\Http; ?>

<header class="page-heading">
    <h1>Личный кабинет</h1>
</header>

<div class="grid">
    <section class="card stack">
        <h2>Учётная запись</h2>
        <dl>
            <dt class="muted">Имя в сообществе</dt>
            <dd><?= Http::e($account['display_name']) ?></dd>
            <dt class="muted">Электронная почта</dt>
            <dd><?= Http::e($account['email']) ?></dd>
            <dt class="muted">Роль</dt>
            <dd><?= $account['role'] === 'moderator' ? 'Модератор' : 'Игрок' ?></dd>
            <dt class="muted">Статус адреса</dt>
            <dd><?= $verified ? 'Подтверждён' : 'Ожидает подтверждения' ?></dd>
        </dl>
    </section>

    <section class="card stack">
        <h2>Подписки на анонсы</h2>
        <?php if (!$verified): ?>
            <p>Откройте ссылку из письма, чтобы подтвердить адрес и выбрать категории рассылки.</p>
            <form method="post" action="/account/verification">
                <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
                <button type="submit">Запросить новое письмо</button>
            </form>
        <?php elseif ($categories === []): ?>
            <p>Категории пока не добавлены.</p>
        <?php else: ?>
            <form method="post" action="/account/subscriptions" class="stack">
                <input type="hidden" name="_csrf" value="<?= Http::e(Http::csrf()) ?>">
                <fieldset class="stack">
                    <legend>Категории email-рассылки</legend>
                    <?php foreach ($categories as $category): ?>
                        <label>
                            <input type="checkbox" name="category_ids[]" value="<?= Http::e($category['id']) ?>"
                                   <?= $category['subscribed'] ? 'checked' : '' ?>>
                            <?= Http::e($category['name']) ?>
                        </label>
                    <?php endforeach; ?>
                </fieldset>
                <div class="actions">
                    <button type="submit">Сохранить подписки</button>
                </div>
            </form>
        <?php endif; ?>
    </section>
</div>
