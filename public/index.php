<?php

declare(strict_types=1);

use AstraCommunity\Announcements;
use AstraCommunity\Http;
use AstraCommunity\Identity;
use AstraCommunity\Infrastructure\Database;
use AstraCommunity\Infrastructure\SchemaMigrations;
use AstraCommunity\Mail\Dashboard;

require dirname(__DIR__) . '/src/bootstrap.php';

$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");

if ($path === '/health') {
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD');
        Http::json(['status' => 'method_not_allowed'], 405);
        return;
    }

    try {
        $db = Database::connect();
        $database = (int) $db->query('SELECT 1')->fetchColumn() === 1 ? 'ok' : 'unavailable';
        $schema = SchemaMigrations::ready($db);
    } catch (RuntimeException) {
        $database ??= 'unavailable';
        $schema = false;
    }

    $ready = $database === 'ok' && $schema;
    Http::json(['status' => $ready ? 'ok' : 'unavailable', 'database' => $database, 'schema' => $schema ? 'ok' : 'unavailable'], $ready ? 200 : 503);
    return;
}

if ($method === 'HEAD') {
    ob_start(static fn (string $body): string => '');
    $method = 'GET';
}

if ($path === '/api/announcements') {
    if ($method !== 'GET') {
        header('Allow: GET, HEAD');
        Http::json(['error' => 'Этот метод не поддерживается.'], 405);
        return;
    }

    try {
        (new Announcements(Database::connect()))->handle($method, $path);
    } catch (PDOException $exception) {
        error_log('[community] Feed database operation failed: ' . $exception->getCode());
        Http::json(['error' => 'Сервис временно недоступен. Повторите запрос позже.'], 503);
    } catch (Throwable $exception) {
        error_log('[community] ' . $exception::class . ' in ' . basename($exception->getFile()) . ':' . $exception->getLine());
        Http::json(['error' => 'При обработке запроса возникла ошибка.'], 500);
    }
    return;
}

try {
    Http::session();
    if ($method !== 'GET' && $method !== 'POST') {
        header('Allow: GET, HEAD, POST');
        Http::fail(405, 'Метод запроса не поддерживается.');
    }
    if ($method === 'POST') {
        Http::verifyCsrf();
    }

    $db = Database::connect();
    $identity = new Identity($db);
    $identity->refreshSession();
    foreach ([$identity, new Announcements($db), new Dashboard($db)] as $controller) {
        if ($controller->handle($method, $path)) {
            return;
        }
    }

    Http::fail(404, 'Страница не найдена.');
} catch (PDOException $exception) {
    error_log('[community] Database operation failed: ' . $exception->getCode());
    Http::fail(503, 'Сервис временно недоступен. Повторите запрос позже.');
} catch (Throwable $exception) {
    error_log('[community] ' . $exception::class . ' in ' . basename($exception->getFile()) . ':' . $exception->getLine());
    Http::fail(500, 'При обработке запроса возникла ошибка.');
}
