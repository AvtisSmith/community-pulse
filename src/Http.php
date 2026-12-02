<?php

declare(strict_types=1);

namespace AstraCommunity;

use RuntimeException;
use Throwable;

final class Http
{
    public static function session(): void
    {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        session_name('community_session');
        $started = session_start([
            'cookie_lifetime' => 0,
            'cookie_path' => '/',
            'cookie_httponly' => true,
            'cookie_samesite' => 'Lax',
            'cookie_secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        if (!$started) {
            throw new RuntimeException('Session storage is unavailable.');
        }
    }

    public static function csrf(): string
    {
        return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    }

    public static function verifyCsrf(): void
    {
        $token = $_SESSION['csrf'] ?? null;
        if (!is_string($token) || !hash_equals($token, self::field('_csrf'))) {
            self::fail(403, 'Форма устарела. Обновите страницу и повторите действие.');
        }
    }

    public static function field(string $name): string
    {
        $value = $_POST[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function user(): ?array
    {
        return $_SESSION['user'] ?? null;
    }

    public static function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            echo json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }
    }

    public static function requireUser(): array
    {
        return self::user() ?? self::redirect('/login');
    }

    public static function requireModerator(): array
    {
        $user = self::requireUser();
        if ($user['role'] !== 'moderator') {
            self::fail(403, 'Эта операция доступна модератору.');
        }

        return $user;
    }

    public static function flash(string $message): void
    {
        $_SESSION['flash'] = $message;
    }

    public static function redirect(string $location): never
    {
        header('Location: ' . $location, true, 303);
        exit;
    }

    public static function fail(int $status, string $message): never
    {
        self::view('Ошибка ' . $status, 'error', ['message' => $message, 'code' => $status], $status);
        exit;
    }

    public static function view(string $title, string $template, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        $flash = $_SESSION['flash'] ?? null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') {
            unset($_SESSION['flash']);
        }
        $viewer = self::user();

        ob_start();
        try {
            (static function (string $template, array $data): void {
                extract($data, EXTR_SKIP);
                require __DIR__ . '/View/' . $template . '.php';
            })($template, $data);
            $content = ob_get_clean();
        } catch (Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        require __DIR__ . '/View/layout.php';
    }
}
