<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use PDO;
use RuntimeException;
use Throwable;

final class Outbox
{
    public function __construct(private readonly PDO $db)
    {
    }

    public static function enqueueConfirmation(PDO $db, int $userId, string $token): void
    {
        $insert = $db->prepare(
            "INSERT INTO mail_outbox (kind, user_id, confirmation_token, next_attempt_at)
             VALUES ('confirmation', ?, ?, UTC_TIMESTAMP(6))",
        );
        $insert->execute([$userId, $token]);
    }

    public static function enqueueAnnouncement(PDO $db, int $announcementId): void
    {
        $insert = $db->prepare(
            "INSERT INTO mail_outbox (kind, user_id, announcement_id, next_attempt_at)
             SELECT 'announcement', u.id, a.id, UTC_TIMESTAMP(6)
             FROM announcements a
             JOIN subscriptions s ON s.category_id = a.category_id
             JOIN users u ON u.id = s.user_id
             WHERE a.id = ? AND a.status = 'published' AND u.verified_at IS NOT NULL
             ON DUPLICATE KEY UPDATE id = mail_outbox.id",
        );
        $insert->execute([$announcementId]);
    }

    public function interrupted(): array
    {
        return $this->db->query(
            "SELECT id, attempt_count FROM mail_outbox WHERE status = 'processing' ORDER BY id",
        )->fetchAll();
    }

    public function claim(): ?array
    {
        $this->db->beginTransaction();
        try {
            $job = $this->db->query(
                "SELECT id, kind, user_id, announcement_id, confirmation_token, attempt_count, created_at
                 FROM mail_outbox
                 WHERE status = 'queued' AND next_attempt_at <= UTC_TIMESTAMP(6)
                 ORDER BY next_attempt_at, id LIMIT 1 FOR UPDATE",
            )->fetch();
            if ($job === false) {
                $this->db->commit();
                return null;
            }

            $job['attempt_count'] = (int) $job['attempt_count'] + 1;
            $this->db->prepare("UPDATE mail_outbox SET status = 'processing', attempt_count = ? WHERE id = ?")
                ->execute([$job['attempt_count'], $job['id']]);
            $this->db->prepare(
                "INSERT INTO mail_attempts (outbox_id, attempt_number, outcome, started_at)
                 VALUES (?, ?, 'started', UTC_TIMESTAMP(6))",
            )->execute([$job['id'], $job['attempt_count']]);
            $this->db->commit();
            return $job;
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function finish(array $job, string $status, string $outcome, string $result, int $delay = 0): void
    {
        $next = $status === 'queued';
        $this->db->beginTransaction();
        try {
            $change = $this->db->prepare(
                "UPDATE mail_outbox
                 SET status = ?, last_result = ?,
                     confirmation_token = IF(?, confirmation_token, NULL),
                     next_attempt_at = IF(?, TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP(6)), next_attempt_at),
                     finished_at = IF(?, NULL, UTC_TIMESTAMP(6))
                 WHERE id = ? AND attempt_count = ? AND status = 'processing'",
            );
            $change->execute([$status, $result, $next ? 1 : 0, $next ? 1 : 0, $delay, $next ? 1 : 0,
                $job['id'], $job['attempt_count']]);
            if ($change->rowCount() !== 1) {
                throw new RuntimeException('Outbox claim state changed');
            }

            $attempt = $this->db->prepare(
                "UPDATE mail_attempts SET outcome = ?, result_code = ?, finished_at = UTC_TIMESTAMP(6)
                 WHERE outbox_id = ? AND attempt_number = ? AND outcome = 'started'",
            );
            $attempt->execute([$outcome, $result, $job['id'], $job['attempt_count']]);
            if ($attempt->rowCount() !== 1) {
                throw new RuntimeException('Outbox attempt state changed');
            }
            $this->db->commit();
        } catch (Throwable $exception) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $exception;
        }
    }

    public function recipient(array $job): ?array
    {
        if ($job['kind'] === 'confirmation') {
            $query = $this->db->prepare(
                'SELECT u.email, u.display_name
                 FROM users u
                 JOIN email_verification_tokens t ON t.user_id = u.id
                 WHERE u.id = ? AND u.verified_at IS NULL AND t.token_hash = ? AND t.expires_at > UTC_TIMESTAMP(6)',
            );
            $query->execute([$job['user_id'], hash('sha256', (string) $job['confirmation_token'])]);
        } else {
            $query = $this->db->prepare(
                "SELECT u.email, a.title, a.body, c.name AS category, c.id AS category_id
                 FROM announcements a
                 JOIN categories c ON c.id = a.category_id
                 JOIN subscriptions s ON s.category_id = c.id
                 JOIN users u ON u.id = s.user_id
                 WHERE a.id = ? AND a.status = 'published' AND u.id = ? AND u.verified_at IS NOT NULL",
            );
            $query->execute([$job['announcement_id'], $job['user_id']]);
        }

        $recipient = $query->fetch();
        return $recipient === false ? null : $recipient;
    }
}
