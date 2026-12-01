<?php

use AstraCommunity\Announcements;
use AstraCommunity\Http;

$statuses = [
    'queued' => 'В очереди',
    'processing' => 'В обработке',
    'sent' => 'Принято SMTP',
    'failed' => 'Ошибка доставки',
    'skipped' => 'Пропущено',
];
$outcomes = [
    'started' => 'Начата',
    'smtp_accepted' => 'Принята SMTP',
    'retry_scheduled' => 'Назначен повтор',
    'failed' => 'Завершена с ошибкой',
    'skipped' => 'Пропущена',
    'interrupted' => 'Прервана',
];
$results = [
    'smtp_250' => 'SMTP 250',
    'smtp_connect' => 'SMTP недоступен',
    'smtp_read' => 'SMTP закрыл соединение',
    'smtp_write' => 'Не удалось передать данные SMTP',
    'smtp_timeout' => 'Истёк срок ожидания ответа SMTP',
    'smtp_protocol' => 'Некорректный ответ SMTP',
    'invalid_recipient' => 'Некорректный адрес получателя',
    'invalid_subject' => 'Некорректная тема письма',
    'subscription_inactive' => 'Подписка не действует',
    'worker_interrupted' => 'Обработка прервана, результат SMTP неизвестен',
];
$explain = static function (?string $code) use ($results): string {
    if ($code !== null && preg_match('/\Asmtp_response_([0-9]{3})\z/', $code, $parts) === 1) {
        return 'Ответ SMTP ' . $parts[1];
    }
    return $results[$code] ?? '—';
};
$time = static function (?string $stamp): void {
    if ($stamp === null) {
        echo '<span class="muted">—</span>';
        return;
    }
    echo '<time datetime="' . Http::e(Announcements::isoTimestamp($stamp)) . '">'
        . Http::e(substr($stamp, 0, 19)) . '</time>';
};
$id = Http::e($campaign['id']);
?>

<header class="page-heading">
    <h1>Рассылка анонса</h1>
    <p><?= Http::e($campaign['title']) ?> · <?= Http::e($campaign['category']) ?></p>
    <div class="actions">
        <a class="button secondary" href="/moderator/announcements">К управлению анонсами</a>
        <a href="/announcements/<?= $id ?>">Открыть анонс</a>
    </div>
</header>

<section class="card">
    <h2>Получатели</h2>
    <?php if ($total === 0): ?>
        <p>На момент публикации у категории не было подписчиков с подтверждённой почтой.</p>
    <?php else: ?>
        <p>Всего: <?= Http::e($total) ?></p>
        <ul>
            <?php foreach ($statuses as $key => $label): ?>
                <li><?= Http::e($label) ?>: <?= Http::e($countsByStatus[$key] ?? 0) ?></li>
            <?php endforeach; ?>
        </ul>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Почта</th>
                        <th scope="col">Статус</th>
                        <th scope="col">Попыток</th>
                        <th scope="col">Последний результат</th>
                        <th scope="col">Повтор или завершение, UTC</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recipients as $recipient): ?>
                        <tr>
                            <th scope="row"><?= Http::e($recipient['email']) ?></th>
                            <td><span class="badge"><?= Http::e($statuses[$recipient['status']]) ?></span></td>
                            <td><?= Http::e($recipient['attempt_count']) ?></td>
                            <td><?= Http::e($explain($recipient['last_result'])) ?></td>
                            <td><?php $time($recipient['finished_at'] ?? ($recipient['status'] === 'queued' ? $recipient['next_attempt_at'] : null)); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($pages > 1): ?>
            <nav class="actions" aria-label="Страницы списка получателей">
                <?php if ($page > 1): ?>
                    <a class="button secondary" href="/moderator/campaigns/<?= $id ?>?page=<?= $page - 1 ?>">Предыдущая</a>
                <?php endif; ?>
                <span class="muted">Страница <?= $page ?> из <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="button secondary" href="/moderator/campaigns/<?= $id ?>?page=<?= $page + 1 ?>">Следующая</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php if ($attempts !== []): ?>
    <section class="card">
        <h2>Последние попытки</h2>
        <div class="table-wrap">
            <table>
                <thead>
                    <tr>
                        <th scope="col">Почта</th>
                        <th scope="col">Номер</th>
                        <th scope="col">Начало, UTC</th>
                        <th scope="col">Итог</th>
                        <th scope="col">Подробность</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($attempts as $attempt): ?>
                        <tr>
                            <th scope="row"><?= Http::e($attempt['email']) ?></th>
                            <td><?= Http::e($attempt['attempt_number']) ?></td>
                            <td><?php $time($attempt['started_at']); ?></td>
                            <td><?= Http::e($outcomes[$attempt['outcome']]) ?></td>
                            <td><?= Http::e($explain($attempt['result_code'])) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </section>
<?php endif; ?>
