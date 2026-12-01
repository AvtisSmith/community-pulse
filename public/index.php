<?php

declare(strict_types=1);

use AstraCommunity\Announcements;
use AstraCommunity\Http;
use AstraCommunity\Identity;
use AstraCommunity\Infrastructure\Database;
use AstraCommunity\Mail\Dashboard;

require dirname(__DIR__) . '/src/bootstrap.php';

$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'; object-src 'none'");

if ($path === '/health') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    if ($method !== 'GET' && $method !== 'HEAD') {
        header('Allow: GET, HEAD', true, 405);
        echo '{"status":"method_not_allowed"}';
        return;
    }

    try {
        $db = Database::connect();
        $database = (int) $db->query('SELECT 1')->fetchColumn() === 1 ? 'ok' : 'unavailable';
        $schema = (int) $db->query("SELECT COUNT(*) FROM schema_migrations WHERE filename = '004_outbox.sql'")->fetchColumn() === 1;
    } catch (RuntimeException) {
        $database ??= 'unavailable';
        $schema = false;
    }

    $ready = $database === 'ok' && $schema;
    http_response_code($ready ? 200 : 503);
    if ($method === 'GET') {
        echo json_encode(['status' => $ready ? 'ok' : 'unavailable', 'database' => $database, 'schema' => $schema ? 'ok' : 'unavailable'], JSON_THROW_ON_ERROR);
    }
    return;
}

if ($method === 'HEAD') {
    ob_start(static fn (string $body): string => '');
    $method = 'GET';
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
    foreach ([new Identity($db), new Announcements($db), new Dashboard($db)] as $controller) {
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
