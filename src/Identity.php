<?php

declare(strict_types=1);

namespace AstraCommunity;

use AstraCommunity\Identity\Credentials;
use AstraCommunity\Mail\Outbox;
use PDO;
use PDOException;
use RuntimeException;
use Throwable;

final class Identity
{
    private const ROUTES = [
        '/register' => ['GET' => 'registerForm', 'POST' => 'register'],
        '/login' => ['GET' => 'loginForm', 'POST' => 'login'],
        '/logout' => ['POST' => 'logout'],
        '/account' => ['GET' => 'account'],
        '/account/subscriptions' => ['POST' => 'subscriptions'],
        '/account/verification' => ['POST' => 'resend'],
        '/confirm' => ['GET' => 'confirmForm', 'POST' => 'confirm'],
        '/unsubscribe' => ['GET' => 'unsubscribeForm', 'POST' => 'unsubscribe'],
    ];

    // Keep the password verification cost comparable when the email is unknown.
    private const DUMMY_PASSWORD_HASH = '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.';

    public function __construct(private readonly PDO $db)
    {
    }

    public function refreshSession(): void
    {
        $user = Http::user();
        if ($user === null) {
            return;
        }

        $query = $this->db->prepare('SELECT id, display_name, email, role FROM users WHERE id = ?');
        $query->execute([$user['id']]);
        $account = $query->fetch();
        if ($account === false) {
            unset($_SESSION['user']);
            return;
        }

        $account['id'] = (int) $account['id'];
        $_SESSION['user'] = $account;
    }

    public function handle(string $method, string $path): bool
    {
        $handlers = self::ROUTES[$path] ?? null;
        if ($handlers === null) {
            return false;
        }

        $handler = $handlers[$method === 'HEAD' ? 'GET' : $method] ?? null;
        if ($handler === null) {
            $methods = isset($handlers['GET']) ? ['HEAD', ...array_keys($handlers)] : array_keys($handlers);
            header('Allow: ' . implode(', ', $methods));
            Http::fail(405, 'Этот метод не поддерживается.');
        }

        $this->$handler();
        return true;
    }

    public static function createUnsubscribeToken(PDO $db, int $userId, int $categoryId): string
    {
        $token = bin2hex(random_bytes(32));
        $insert = $db->prepare(
            'INSERT INTO unsubscribe_tokens (token_hash, user_id, category_id, created_at)
             VALUES (?, ?, ?, UTC_TIMESTAMP(6))'
        );
        $insert->execute([hash('sha256', $token), $userId, $categoryId]);
        return $token;
    }

    private function registerForm(): void
    {
        Http::view('Регистрация', 'identity/register');
    }

    private function register(): void
    {
        $name = trim(Http::field('display_name'));
        $email = Credentials::email(Http::field('email'));
        $password = Http::field('password');
        $data = ['name' => $name, 'email' => $email];

        if (!Credentials::validName($name) || !Credentials::validEmail($email)
            || !Credentials::validNewPassword($password)) {
            Http::view('Регистрация', 'identity/register', $data + [
                'error' => 'Проверьте имя, адрес электронной почты и длину пароля.',
            ], 422);
            return;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $userId = $this->transaction(function () use ($name, $email, $passwordHash): int {
                $insert = $this->db->prepare(
                    "INSERT INTO users (display_name, email, password_hash, role)
                     VALUES (?, ?, ?, 'player')"
                );
                $insert->execute([$name, $email, $passwordHash]);
                $id = (int) $this->db->lastInsertId();
                $this->queueVerification($id);
                return $id;
            });
        } catch (PDOException $error) {
            if ((int) ($error->errorInfo[1] ?? 0) !== 1062) {
                throw $error;
            }
            Http::view('Регистрация', 'identity/register', $data + [
                'error' => 'Учётная запись с этим адресом уже существует.',
            ], 409);
            return;
        }

        $this->startSession($userId, $name, $email, 'player');
        Http::flash('Учётная запись создана. Проверьте почту для подтверждения адреса.');
        Http::redirect('/account');
    }

    private function loginForm(): void
    {
        Http::view('Вход', 'identity/login');
    }

    private function login(): void
    {
        $email = Credentials::email(Http::field('email'));
        $password = Http::field('password');
        if (!Credentials::validEmail($email) || !Credentials::validLoginPassword($password)) {
            Http::view('Вход', 'identity/login', [
                'email' => $email,
                'error' => 'Введите корректный адрес и пароль.',
            ], 422);
            return;
        }

        $address = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $emailBucket = hash('sha256', "email\n{$address}\n{$email}");
        if (!$this->allowLoginAttempt(hash('sha256', "address\n{$address}"), 40)
            || !$this->allowLoginAttempt($emailBucket, 6)) {
            header('Retry-After: 900');
            Http::view('Вход', 'identity/login', [
                'email' => $email,
                'error' => 'Слишком много попыток. Попробуйте снова через 15 минут.',
            ], 429);
            return;
        }

        $query = $this->db->prepare(
            'SELECT id, display_name, email, role, password_hash FROM users WHERE email = ?'
        );
        $query->execute([$email]);
        $user = $query->fetch();
        $matches = password_verify($password, $user['password_hash'] ?? self::DUMMY_PASSWORD_HASH);
        if ($user === false || !$matches) {
            Http::view('Вход', 'identity/login', [
                'email' => $email,
                'error' => 'Неверный адрес или пароль.',
            ], 422);
            return;
        }

        $reset = $this->db->prepare('DELETE FROM login_attempts WHERE bucket_hash = ?');
        $reset->execute([$emailBucket]);
        $this->db->exec('DELETE FROM login_attempts WHERE window_started_at < UTC_TIMESTAMP(6) - INTERVAL 1 DAY LIMIT 100');

        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $update = $this->db->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        $this->startSession((int) $user['id'], $user['display_name'], $user['email'], $user['role']);
        Http::flash('Вход выполнен.');
        Http::redirect('/account');
    }

    private function allowLoginAttempt(string $bucket, int $limit): bool
    {
        $record = $this->db->prepare(
            'INSERT INTO login_attempts (bucket_hash, attempts, window_started_at) VALUES (?, 1, UTC_TIMESTAMP(6))
             ON DUPLICATE KEY UPDATE
                 attempts = IF(window_started_at <= UTC_TIMESTAMP(6) - INTERVAL 15 MINUTE, 1, LEAST(attempts + 1, 1000)),
                 window_started_at = IF(window_started_at <= UTC_TIMESTAMP(6) - INTERVAL 15 MINUTE,
                                        UTC_TIMESTAMP(6), window_started_at)'
        );
        $record->execute([$bucket]);
        $read = $this->db->prepare('SELECT attempts FROM login_attempts WHERE bucket_hash = ?');
        $read->execute([$bucket]);
        return (int) $read->fetchColumn() <= $limit;
    }

    private function startSession(int $id, string $name, string $email, string $role): void
    {
        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Could not renew the session ID.');
        }
        $_SESSION = ['user' => ['id' => $id, 'display_name' => $name, 'email' => $email, 'role' => $role]];
    }

    private function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
        Http::flash('Вы вышли из учётной записи.');
        Http::redirect('/');
    }

    private function account(): void
    {
        $user = Http::requireUser();
        $record = $this->findAccount((int) $user['id']);
        if ($record === false) {
            Http::fail(401, 'Учётная запись недоступна. Войдите снова.');
        }

        $categories = [];
        $verified = $record['verified_at'] !== null;
        if ($verified) {
            $query = $this->db->prepare(
                'SELECT c.id, c.name, s.user_id IS NOT NULL AS subscribed FROM categories c
                 LEFT JOIN subscriptions s ON s.category_id = c.id AND s.user_id = ?
                 ORDER BY c.name, c.id'
            );
            $query->execute([$user['id']]);
            $categories = $query->fetchAll();
        }

        Http::view('Личный кабинет', 'identity/account', [
            'account' => $user,
            'verified' => $verified,
            'categories' => $categories,
        ]);
    }

    private function subscriptions(): void
    {
        $id = (int) Http::requireUser()['id'];
        $requested = $_POST['category_ids'] ?? [];
        if (!is_array($requested) || count($requested) > 100) {
            Http::fail(422, 'Выберите категории из списка.');
        }
        $selected = [];
        foreach ($requested as $value) {
            $categoryId = is_string($value) ? filter_var($value, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]) : false;
            if ($categoryId === false) {
                Http::fail(422, 'Выберите категории из списка.');
            }
            $selected[] = $categoryId;
        }
        $selected = array_unique($selected);

        $result = $this->transaction(function () use ($id, $selected): int {
            $user = $this->findAccount($id, lock: true);
            if ($user === false || $user['verified_at'] === null) {
                return 403;
            }

            $available = $this->db->query('SELECT id FROM categories')->fetchAll(PDO::FETCH_COLUMN);
            if (array_diff($selected, $available) !== []) {
                return 422;
            }

            $query = $this->db->prepare('SELECT category_id FROM subscriptions WHERE user_id = ?');
            $query->execute([$id]);
            $previous = $query->fetchAll(PDO::FETCH_COLUMN);
            $remove = $this->db->prepare('DELETE FROM subscriptions WHERE user_id = ? AND category_id = ?');
            foreach (array_diff($previous, $selected) as $categoryId) {
                $remove->execute([$id, $categoryId]);
            }
            $add = $this->db->prepare('INSERT INTO subscriptions (user_id, category_id) VALUES (?, ?)');
            foreach (array_diff($selected, $previous) as $categoryId) {
                $add->execute([$id, $categoryId]);
            }
            return 200;
        });

        if ($result === 403) {
            Http::fail(403, 'Подтвердите адрес электронной почты, чтобы настроить подписки.');
        }
        if ($result === 422) {
            Http::fail(422, 'Выберите категории из списка.');
        }
        Http::flash('Подписки сохранены.');
        Http::redirect('/account');
    }

    private function resend(): void
    {
        $id = (int) Http::requireUser()['id'];
        $result = $this->transaction(function () use ($id): string {
            $user = $this->findAccount($id, lock: true);
            if ($user === false || $user['verified_at'] !== null) {
                return 'inactive';
            }

            $query = $this->db->prepare(
                'SELECT 1 FROM email_verification_tokens WHERE user_id = ?
                 AND created_at > UTC_TIMESTAMP(6) - INTERVAL 60 SECOND'
            );
            $query->execute([$id]);
            if ($query->fetchColumn() !== false) {
                return 'cooldown';
            }

            $this->queueVerification($id);
            return 'queued';
        });

        if ($result === 'cooldown') {
            header('Retry-After: 60');
            Http::fail(429, 'Повторно запросить письмо можно через минуту после предыдущего запроса.');
        }
        if ($result === 'queued') {
            Http::flash('Запрошено новое письмо для подтверждения адреса. Предыдущая ссылка больше недействительна.');
        }
        Http::redirect('/account');
    }

    private function queueVerification(int $userId): void
    {
        $token = bin2hex(random_bytes(32));
        $remove = $this->db->prepare('DELETE FROM email_verification_tokens WHERE user_id = ?');
        $remove->execute([$userId]);
        $query = $this->db->prepare(
            'INSERT INTO email_verification_tokens (user_id, token_hash, expires_at, created_at)
             VALUES (?, ?, UTC_TIMESTAMP(6) + INTERVAL 1 DAY, UTC_TIMESTAMP(6))'
        );
        $query->execute([$userId, hash('sha256', $token)]);
        Outbox::enqueueConfirmation($this->db, $userId, $token);
    }

    private function confirmForm(): void
    {
        $token = $this->checkToken($_GET['token'] ?? null);
        if ($this->verificationUser($token) === false) {
            Http::fail(410, 'Ссылка недействительна или срок её действия истёк.');
        }
        $heading = 'Подтверждение адреса';
        Http::view($heading, 'identity/token', [
            'heading' => $heading,
            'token' => $token,
            'action' => '/confirm',
            'description' => 'Подтвердите адрес электронной почты для подписки на анонсы.',
            'button' => 'Подтвердить адрес',
        ]);
    }

    private function confirm(): void
    {
        $token = $this->checkToken(Http::field('token'));
        $id = $this->verificationUser($token);
        if ($id === false) {
            Http::fail(410, 'Ссылка недействительна или срок её действия истёк.');
        }

        $confirmed = $this->transaction(function () use ($id, $token): bool {
            if ($this->findAccount((int) $id, lock: true) === false) {
                return false;
            }
            $delete = $this->db->prepare(
                'DELETE FROM email_verification_tokens WHERE user_id = ? AND token_hash = ?
                 AND expires_at > UTC_TIMESTAMP(6)'
            );
            $delete->execute([$id, hash('sha256', $token)]);
            if ($delete->rowCount() !== 1) {
                return false;
            }
            $update = $this->db->prepare('UPDATE users SET verified_at = UTC_TIMESTAMP(6) WHERE id = ?');
            $update->execute([$id]);
            return true;
        });

        if (!$confirmed) {
            Http::fail(410, 'Ссылка недействительна или срок её действия истёк.');
        }
        Http::flash('Адрес подтверждён. Теперь доступны подписки на анонсы.');
        Http::redirect((int) (Http::user()['id'] ?? 0) === (int) $id ? '/account' : '/');
    }

    private function verificationUser(string $token): int|string|false
    {
        $query = $this->db->prepare(
            'SELECT user_id FROM email_verification_tokens WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP(6)'
        );
        $query->execute([hash('sha256', $token)]);
        return $query->fetchColumn();
    }

    private function unsubscribeForm(): void
    {
        $token = $this->checkToken($_GET['token'] ?? null);
        $subscription = $this->unsubscribeTarget($token);
        $heading = 'Отписка от анонсов';
        Http::view($heading, 'identity/token', [
            'heading' => $heading,
            'token' => $token,
            'action' => '/unsubscribe',
            'description' => 'Отменить подписку на категорию «' . $subscription['name'] . '»?',
            'button' => 'Отписаться',
        ]);
    }

    private function unsubscribe(): void
    {
        $token = $this->checkToken(Http::field('token'));
        $target = $this->unsubscribeTarget($token);
        $this->transaction(function () use ($target): void {
            if ($this->findAccount((int) $target['user_id'], lock: true) === false) {
                return;
            }
            $delete = $this->db->prepare('DELETE FROM subscriptions WHERE user_id = ? AND category_id = ?');
            $delete->execute([$target['user_id'], $target['category_id']]);
        });

        Http::flash('Подписка на категорию «' . $target['name'] . '» отключена.');
        Http::redirect('/');
    }

    private function unsubscribeTarget(string $token): array
    {
        $query = $this->db->prepare(
            'SELECT t.user_id, t.category_id, c.name FROM unsubscribe_tokens t
             JOIN categories c ON c.id = t.category_id WHERE t.token_hash = ?'
        );
        $query->execute([hash('sha256', $token)]);
        $target = $query->fetch();
        if ($target === false) {
            Http::fail(410, 'Ссылка для отписки недействительна.');
        }
        return $target;
    }

    private function checkToken(mixed $value): string
    {
        header('Cache-Control: no-store');
        header('Referrer-Policy: no-referrer');
        if (!is_string($value) || preg_match('/\A[0-9a-f]{64}\z/', $value) !== 1) {
            Http::fail(410, 'Ссылка недействительна или срок её действия истёк.');
        }
        return $value;
    }

    private function findAccount(int $id, bool $lock = false): array|false
    {
        $query = $this->db->prepare('SELECT verified_at FROM users WHERE id = ?' . ($lock ? ' FOR UPDATE' : ''));
        $query->execute([$id]);
        return $query->fetch();
    }

    private function transaction(callable $change): mixed
    {
        $this->db->beginTransaction();
        try {
            $result = $change();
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
