<?php

declare(strict_types=1);

namespace AstraCommunity\Announcements;

use AstraCommunity\Mail\Outbox;
use PDO;
use Throwable;

final class AnnouncementRepository
{
    public function __construct(private PDO $db)
    {
    }

    public function categories(): array
    {
        return $this->db->query('SELECT id, slug, name FROM categories ORDER BY id')->fetchAll();
    }

    public function publicPage(?int $categoryId, int $limit, int $offset): array
    {
        $categoryFilter = $categoryId === null ? '' : ' AND a.category_id = :category_id';
        $statement = $this->db->prepare(
            "SELECT a.id, a.title, a.published_at, c.slug AS category_slug, c.name AS category_name,
                    LEFT(a.body, 220) AS excerpt, CHAR_LENGTH(a.body) > 220 AS has_more
             FROM announcements a JOIN categories c ON a.category_id = c.id
             WHERE a.status = 'published'{$categoryFilter}
             ORDER BY a.published_at DESC, a.id DESC LIMIT :limit OFFSET :offset",
        );
        if ($categoryId !== null) {
            $statement->bindValue('category_id', $categoryId, PDO::PARAM_INT);
        }
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function moderatorPage(int $limit, int $offset): array
    {
        $statement = $this->db->prepare(
            'SELECT a.id, a.title, a.status, a.scheduled_at, a.published_at,
                    a.updated_at, c.name AS category_name
             FROM announcements a JOIN categories c ON a.category_id = c.id
             ORDER BY a.updated_at DESC, a.id DESC LIMIT :limit OFFSET :offset',
        );
        $statement->bindValue('limit', $limit, PDO::PARAM_INT);
        $statement->bindValue('offset', $offset, PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    public function find(int $id, bool $publicOnly = false): ?array
    {
        $publicFilter = $publicOnly ? " AND a.status = 'published'" : '';
        $statement = $this->db->prepare(
            "SELECT a.id, a.category_id, a.title, a.body, a.status, a.scheduled_at,
                    a.published_at, a.updated_at, c.slug AS category_slug, c.name AS category_name
             FROM announcements a JOIN categories c ON a.category_id = c.id
             WHERE a.id = :id{$publicFilter}",
        );
        $statement->execute(['id' => $id]);

        return $statement->fetch() ?: null;
    }

    public function createDraft(int $authorId, int $categoryId, string $title, string $body): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO announcements (author_id, category_id, title, body)
             VALUES (:author_id, :category_id, :title, :body)',
        );
        $statement->execute([
            'author_id' => $authorId,
            'category_id' => $categoryId,
            'title' => $title,
            'body' => $body,
        ]);

        return (int) $this->db->lastInsertId();
    }

    public function revise(int $id, string $version, array $input, string $action, ?string $scheduledAt): string
    {
        return $this->transaction(function () use ($id, $version, $input, $action, $scheduledAt): string {
            $lock = $this->db->prepare('SELECT status, updated_at, scheduled_at FROM announcements WHERE id = :id FOR UPDATE');
            $lock->execute(['id' => $id]);
            $current = $lock->fetch();
            if ($current === false) {
                return 'missing';
            }
            if ($current['status'] === 'published' || $current['updated_at'] !== $version) {
                return 'conflict';
            }

            [$status, $schedule] = match ($action) {
                'save' => [$current['status'], $current['scheduled_at']],
                'draft' => ['draft', null],
                'schedule' => ['scheduled', $scheduledAt],
                'publish' => ['published', null],
            };
            if ($action === 'schedule' && $schedule <= $this->db->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn()) {
                return 'past';
            }

            $statement = $this->db->prepare(
                'UPDATE announcements SET category_id = :category_id, title = :title, body = :body,
                    status = :status, scheduled_at = :scheduled_at,
                    published_at = IF(:publishing = 1, UTC_TIMESTAMP(6), NULL),
                    updated_at = GREATEST(UTC_TIMESTAMP(6), updated_at + INTERVAL 1 MICROSECOND)
                 WHERE id = :id',
            );
            $statement->execute([
                'id' => $id,
                'category_id' => $input['category_id'],
                'title' => $input['title'],
                'body' => $input['body'],
                'status' => $status,
                'scheduled_at' => $schedule,
                'publishing' => (int) ($status === 'published'),
            ]);
            if ($status === 'published') {
                Outbox::enqueueAnnouncement($this->db, $id);
            }

            return $status;
        });
    }

    public function publishNextDue(): bool
    {
        return $this->transaction(function (): bool {
            $id = $this->db->query(
                "SELECT id FROM announcements
                 WHERE status = 'scheduled' AND scheduled_at <= UTC_TIMESTAMP(6)
                 ORDER BY scheduled_at, id LIMIT 1 FOR UPDATE SKIP LOCKED",
            )->fetchColumn();
            if ($id === false) {
                return false;
            }

            $statement = $this->db->prepare(
                "UPDATE announcements SET status = 'published', scheduled_at = NULL,
                    published_at = UTC_TIMESTAMP(6),
                    updated_at = GREATEST(UTC_TIMESTAMP(6), updated_at + INTERVAL 1 MICROSECOND)
                 WHERE id = :id",
            );
            $statement->execute(['id' => $id]);
            Outbox::enqueueAnnouncement($this->db, (int) $id);

            return true;
        });
    }

    private function transaction(callable $work): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $work();
            $this->db->commit();

            return $result;
        } catch (Throwable $error) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $error;
        }
    }
}
