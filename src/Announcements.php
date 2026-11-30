<?php

declare(strict_types=1);

namespace AstraCommunity;

use AstraCommunity\Announcements\AnnouncementRepository;
use DateTimeImmutable;
use DateTimeZone;
use PDO;

final class Announcements
{
    private const PAGE_SIZE = 12;
    private const PUBLICATION_BATCH = 20;

    private AnnouncementRepository $repository;

    public function __construct(PDO $db)
    {
        $this->repository = new AnnouncementRepository($db);
    }

    public function handle(string $method, string $path): bool
    {
        if ($method === 'HEAD') {
            $method = 'GET';
        }

        if ($method === 'GET' && in_array($path, ['/', '/announcements', '/api/announcements'], true)) {
            $this->showFeed($path === '/api/announcements');
            return true;
        }
        if ($method === 'GET' && preg_match('~\A/announcements/([1-9][0-9]*)\z~', $path, $match) === 1) {
            $this->showAnnouncement($this->id($match[1]));
            return true;
        }
        if ($path === '/moderator/announcements') {
            if ($method === 'GET') {
                $this->showModeratorQueue();
                return true;
            }
            if ($method === 'POST') {
                $this->createDraft();
                return true;
            }
        }
        if ($method === 'GET' && $path === '/moderator/announcements/new') {
            Http::requireModerator();
            $this->editor(null, $this->repository->categories());
            return true;
        }
        if ($method === 'GET' && preg_match('~\A/moderator/announcements/([1-9][0-9]*)/edit\z~', $path, $match) === 1) {
            Http::requireModerator();
            $announcement = $this->editableAnnouncement($this->id($match[1]));
            $this->editor($announcement, $this->repository->categories());
            return true;
        }
        if ($method === 'POST' && preg_match('~\A/moderator/announcements/([1-9][0-9]*)\z~', $path, $match) === 1) {
            $this->reviseAnnouncement($this->id($match[1]));
            return true;
        }

        return false;
    }

    public function publishDue(): int
    {
        $published = 0;
        while ($published < self::PUBLICATION_BATCH && $this->repository->publishNextDue()) {
            ++$published;
        }

        return $published;
    }

    private function showFeed(bool $asJson): void
    {
        $category = $_GET['category'] ?? '';
        if (!is_string($category)) {
            $this->failFeed(400, 'Укажите одну категорию.', $asJson);
        }
        $categories = $this->repository->categories();
        $categoryIds = array_column($categories, 'id', 'slug');
        if ($category !== '' && !isset($categoryIds[$category])) {
            $this->failFeed(404, 'Категория не найдена.', $asJson);
        }

        $page = $this->page($asJson);
        $categoryId = $category === '' ? null : (int) $categoryIds[$category];
        $posts = $this->repository->publicPage($categoryId, self::PAGE_SIZE + 1, self::PAGE_SIZE * ($page - 1));
        $hasNext = count($posts) > self::PAGE_SIZE;
        $posts = array_slice($posts, 0, self::PAGE_SIZE);

        if ($asJson) {
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode([
                'announcements' => array_map(static fn (array $post): array => [
                    'id' => (int) $post['id'],
                    'title' => $post['title'],
                    'category' => ['slug' => $post['category_slug'], 'name' => $post['category_name']],
                    'published_at' => self::isoTimestamp($post['published_at']),
                    'url' => '/announcements/' . $post['id'],
                ], $posts),
                'page' => $page,
                'has_next' => $hasNext,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            return;
        }

        Http::view('Анонсы', 'announcements/feed', compact('categories', 'category', 'posts', 'page', 'hasNext'));
    }

    private function showAnnouncement(int $id): void
    {
        $announcement = $this->repository->find($id, publicOnly: true);
        if ($announcement === null) {
            Http::fail(404, 'Анонс не найден.');
        }

        Http::view($announcement['title'], 'announcements/detail', compact('announcement'));
    }

    private function showModeratorQueue(): void
    {
        Http::requireModerator();
        $page = $this->page();
        $posts = $this->repository->moderatorPage(self::PAGE_SIZE + 1, self::PAGE_SIZE * ($page - 1));
        $hasNext = count($posts) > self::PAGE_SIZE;
        $posts = array_slice($posts, 0, self::PAGE_SIZE);

        Http::view('Управление анонсами', 'announcements/moderator', compact('posts', 'page', 'hasNext'));
    }

    private function createDraft(): void
    {
        $moderator = Http::requireModerator();
        $categories = $this->repository->categories();
        $input = $this->formInput();
        $errors = $this->validate($input, $categories);
        if ($errors !== []) {
            $this->editor(null, $categories, $input, $errors);
            return;
        }

        $id = $this->repository->createDraft((int) $moderator['id'], (int) $input['category_id'], $input['title'], $input['body']);
        Http::flash('Черновик сохранён.');
        Http::redirect('/moderator/announcements/' . $id . '/edit');
    }

    private function reviseAnnouncement(int $id): void
    {
        Http::requireModerator();
        $announcement = $this->editableAnnouncement($id);
        $version = Http::field('version');
        if ($announcement['updated_at'] !== $version) {
            Http::fail(409, 'Анонс был изменён. Откройте его заново из списка анонсов.');
        }

        $action = Http::field('action');
        if (!in_array($action, ['save', 'schedule', 'publish', 'draft'], true)) {
            Http::fail(400, 'Выберите действие с анонсом.');
        }
        $categories = $this->repository->categories();
        $input = $this->formInput();
        $errors = $this->validate($input, $categories);
        $scheduledAt = null;
        if ($action === 'schedule') {
            $scheduledAt = $this->parseSchedule($input['scheduled_at']);
            if ($scheduledAt === null) {
                $errors[] = 'Укажите дату и время публикации по UTC.';
            }
        }
        if ($errors !== []) {
            $this->editor($announcement, $categories, $input, $errors);
            return;
        }

        $result = $this->repository->revise($id, $version, $input, $action, $scheduledAt);
        if ($result === 'missing') {
            Http::fail(404, 'Анонс не найден.');
        }
        if ($result === 'conflict') {
            Http::fail(409, 'Анонс был изменён. Откройте его заново из списка анонсов.');
        }
        if ($result === 'past') {
            $this->editor($announcement, $categories, $input, ['Укажите время публикации в будущем по UTC.']);
            return;
        }

        Http::flash(match ($action) {
            'publish' => 'Анонс опубликован. Рассылка поставлена в очередь.',
            'schedule' => 'Публикация запланирована.',
            'draft' => 'Расписание снято. Анонс возвращён в черновики.',
            'save' => 'Изменения сохранены.',
        });
        Http::redirect($result === 'published' ? '/moderator/campaigns/' . $id : '/moderator/announcements/' . $id . '/edit');
    }

    private function editableAnnouncement(int $id): array
    {
        $announcement = $this->repository->find($id);
        if ($announcement === null) {
            Http::fail(404, 'Анонс не найден.');
        }
        if ($announcement['status'] === 'published') {
            Http::fail(409, 'Этот анонс уже опубликован. Его можно открыть в ленте.');
        }

        return $announcement;
    }

    private function editor(?array $announcement, array $categories, ?array $input = null, array $errors = []): void
    {
        $title = $announcement === null ? 'Новый анонс' : 'Редактирование анонса';
        $input ??= [
            'title' => $announcement['title'] ?? '',
            'body' => $announcement['body'] ?? '',
            'category_id' => (string) ($announcement['category_id'] ?? ''),
            'scheduled_at' => isset($announcement['scheduled_at'])
                ? str_replace(' ', 'T', substr($announcement['scheduled_at'], 0, 16))
                : '',
        ];
        Http::view($title, 'announcements/editor', compact('title', 'announcement', 'categories', 'input', 'errors'), $errors === [] ? 200 : 422);
    }

    private function formInput(): array
    {
        return [
            'title' => trim(Http::field('title')),
            'body' => trim(Http::field('body')),
            'category_id' => Http::field('category_id'),
            'scheduled_at' => Http::field('scheduled_at'),
        ];
    }

    private function validate(array $input, array $categories): array
    {
        $errors = [];
        if (preg_match('/\A[^\r\n]{1,160}\z/u', $input['title']) !== 1) {
            $errors[] = 'Заголовок должен содержать от 1 до 160 символов в одной строке.';
        }
        if (preg_match('/\A.{1,10000}\z/us', $input['body']) !== 1) {
            $errors[] = 'Текст должен содержать от 1 до 10 000 символов.';
        }
        $categoryIds = array_map('strval', array_column($categories, 'id'));
        if (!in_array($input['category_id'], $categoryIds, true)) {
            $errors[] = 'Выберите категорию из списка.';
        }

        return $errors;
    }

    private function parseSchedule(string $value): ?string
    {
        if (preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}\z/', $value) !== 1) {
            return null;
        }
        $schedule = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('UTC'));
        if ($schedule === false || $schedule->format('Y-m-d\TH:i') !== $value) {
            return null;
        }

        return $schedule->format('Y-m-d H:i:s');
    }

    private function id(string $value): int
    {
        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            Http::fail(404, 'Анонс не найден.');
        }

        return $id;
    }

    private function page(bool $asJson = false): int
    {
        $page = filter_var($_GET['page'] ?? '1', FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => intdiv(PHP_INT_MAX, self::PAGE_SIZE)],
        ]);
        if ($page === false) {
            $this->failFeed(400, 'Укажите корректный номер страницы.', $asJson);
        }

        return $page;
    }

    private function failFeed(int $status, string $message, bool $asJson): never
    {
        if (!$asJson) {
            Http::fail($status, $message);
        }

        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo json_encode(['error' => $message], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        exit;
    }

    public static function isoTimestamp(string $value): string
    {
        return str_replace(' ', 'T', substr($value, 0, 19)) . 'Z';
    }
}
