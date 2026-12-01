<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use AstraCommunity\Announcements;
use AstraCommunity\Identity;
use InvalidArgumentException;
use PDO;

final class Worker
{
    private const int MAX_ATTEMPTS = 3;
    private const int BATCH_SIZE = 25;

    private readonly Outbox $outbox;

    public function __construct(
        private readonly PDO $db,
        private readonly SmtpTransport $smtp,
        private readonly string $appUrl,
        private readonly int $retrySeconds,
    ) {
        $url = parse_url($appUrl);
        if ($url === false || !in_array($url['scheme'] ?? '', ['http', 'https'], true)
            || !isset($url['host']) || isset($url['user']) || isset($url['pass'])
            || isset($url['query']) || isset($url['fragment'])
            || !in_array($url['path'] ?? '', ['', '/'], true)
            || filter_var($appUrl, FILTER_VALIDATE_URL) === false
            || $retrySeconds < 1 || $retrySeconds > 3600) {
            throw new InvalidArgumentException('Invalid mailing link or retry settings');
        }
        $this->outbox = new Outbox($db);
    }

    public function tick(): array
    {
        $database = (string) $this->db->query('SELECT DATABASE()')->fetchColumn();
        $lockName = 'astra-worker-' . substr(hash('sha256', $database), 0, 40);
        $lock = $this->db->prepare('SELECT GET_LOCK(?, 0)');
        $lock->execute([$lockName]);
        if ((int) $lock->fetchColumn() !== 1) {
            return ['busy' => true, 'published' => 0, 'processed' => 0, 'recovered' => 0];
        }

        try {
            $recovered = $this->recoverInterrupted();
            $published = (new Announcements($this->db))->publishDue();
            $processed = 0;
            while ($processed < self::BATCH_SIZE && ($job = $this->outbox->claim()) !== null) {
                $this->deliver($job);
                $processed++;
            }
            return ['busy' => false, 'published' => $published, 'processed' => $processed, 'recovered' => $recovered];
        } finally {
            $this->db->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        }
    }

    private function recoverInterrupted(): int
    {
        $jobs = $this->outbox->interrupted();
        foreach ($jobs as $job) {
            $retry = (int) $job['attempt_count'] < self::MAX_ATTEMPTS;
            $this->outbox->finish($job, $retry ? 'queued' : 'failed', 'interrupted', 'worker_interrupted',
                $this->retryDelay((int) $job['attempt_count']));
        }
        return count($jobs);
    }

    private function deliver(array $job): void
    {
        $recipient = $this->outbox->recipient($job);
        if ($recipient === null) {
            $this->skip($job);
            return;
        }

        try {
            $message = $this->message($job, $recipient);
            $messageId = hash('sha256', $job['id'] . '|' . $job['created_at'] . '|' . $recipient['email']);
            $sent = $this->smtp->send($recipient['email'], $message, $messageId, function () use ($job, $recipient): bool {
                $current = $this->outbox->recipient($job);
                return $current !== null && $current['email'] === $recipient['email']
                    && ($current['category_id'] ?? null) === ($recipient['category_id'] ?? null);
            });
        } catch (SmtpError $exception) {
            $retry = $exception->retryable && (int) $job['attempt_count'] < self::MAX_ATTEMPTS;
            $this->outbox->finish($job, $retry ? 'queued' : 'failed', $retry ? 'retry_scheduled' : 'failed',
                $exception->getMessage(), $this->retryDelay((int) $job['attempt_count']));
            return;
        }

        if ($sent) {
            $this->outbox->finish($job, 'sent', 'smtp_accepted', 'smtp_250');
        } else {
            $this->skip($job);
        }
    }

    private function message(array $job, array $recipient): Message
    {
        $base = rtrim($this->appUrl, '/');
        if ($job['kind'] === 'confirmation') {
            $link = $base . '/confirm?token=' . rawurlencode($job['confirmation_token']);
            return Message::confirmation($recipient['display_name'], $link);
        }

        $token = Identity::createUnsubscribeToken($this->db, (int) $job['user_id'], (int) $recipient['category_id']);
        $link = $base . '/unsubscribe?token=' . rawurlencode($token);
        return Message::announcement($recipient['title'], $recipient['body'], $recipient['category'], $link);
    }

    private function retryDelay(int $attempt): int
    {
        return $this->retrySeconds * (2 ** ($attempt - 1));
    }

    private function skip(array $job): void
    {
        $reason = $job['kind'] === 'confirmation' ? 'confirmation_inactive' : 'subscription_inactive';
        $this->outbox->finish($job, 'skipped', 'skipped', $reason);
    }
}
