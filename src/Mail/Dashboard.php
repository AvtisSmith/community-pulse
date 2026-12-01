<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use AstraCommunity\Http;
use PDO;

final class Dashboard
{
    private const int PAGE_SIZE = 30;

    public function __construct(private readonly PDO $db)
    {
    }

    public function handle(string $method, string $path): bool
    {
        if (preg_match('~\A/moderator/campaigns/([1-9][0-9]*)\z~', $path, $parts) !== 1) {
            return false;
        }
        Http::requireModerator();
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            header('Allow: GET, HEAD');
            Http::fail(405, 'Эта страница поддерживает только просмотр.');
        }
        $id = filter_var($parts[1], FILTER_VALIDATE_INT);
        if ($id === false) {
            Http::fail(404, 'Рассылка не найдена.');
        }
        $announcement = $this->db->prepare(
            "SELECT a.id, a.title, a.published_at, c.name AS category
             FROM announcements a JOIN categories c ON c.id = a.category_id
             WHERE a.id = ? AND a.status = 'published'",
        );
        $announcement->execute([$id]);
        $campaign = $announcement->fetch();
        if ($campaign === false) {
            Http::fail(404, 'Рассылка не найдена.');
        }

        $counts = $this->db->prepare('SELECT status, COUNT(*) FROM mail_outbox WHERE announcement_id = ? GROUP BY status');
        $counts->execute([$id]);
        $countsByStatus = $counts->fetchAll(PDO::FETCH_KEY_PAIR);
        $total = array_sum($countsByStatus);
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false) {
            Http::fail(400, 'Номер страницы должен быть целым положительным числом.');
        }
        if ($page > $pages) {
            Http::fail(404, 'Страница получателей не найдена.');
        }

        $recipients = $this->db->prepare(
            'SELECT o.status, o.attempt_count, o.last_result, o.next_attempt_at, o.finished_at, u.email
             FROM mail_outbox o JOIN users u ON u.id = o.user_id
             WHERE o.announcement_id = :announcement_id
             ORDER BY o.id LIMIT :limit OFFSET :offset',
        );
        $recipients->bindValue('announcement_id', $id, PDO::PARAM_INT);
        $recipients->bindValue('limit', self::PAGE_SIZE, PDO::PARAM_INT);
        $recipients->bindValue('offset', ($page - 1) * self::PAGE_SIZE, PDO::PARAM_INT);
        $recipients->execute();

        $attempts = $this->db->prepare(
            'SELECT m.attempt_number, m.outcome, m.result_code, m.started_at, u.email
             FROM mail_attempts m JOIN mail_outbox o ON o.id = m.outbox_id JOIN users u ON u.id = o.user_id
             WHERE o.announcement_id = ?
             ORDER BY m.started_at DESC, m.outbox_id DESC, m.attempt_number DESC LIMIT 25',
        );
        $attempts->execute([$id]);

        Http::view('Рассылка анонса', 'mail/dashboard', [
            'campaign' => $campaign,
            'countsByStatus' => $countsByStatus,
            'total' => $total,
            'recipients' => $recipients->fetchAll(),
            'attempts' => $attempts->fetchAll(),
            'page' => $page,
            'pages' => $pages,
        ]);
        return true;
    }
}
