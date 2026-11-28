<?php

declare(strict_types=1);

use AstraCommunity\Infrastructure\Database;

$path = explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path !== '/' && $path !== '/health') {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    if ($method !== 'HEAD') {
        echo "Страница не найдена.\n";
    }
    return;
}

if ($method !== 'GET' && $method !== 'HEAD') {
    http_response_code(405);
    header('Allow: GET, HEAD');
    header('Content-Type: text/plain; charset=utf-8');
    echo "Метод запроса не поддерживается.\n";
    return;
}

if ($path === '/') {
    header('Content-Type: text/html; charset=utf-8');
    if ($method === 'GET') {
        require dirname(__DIR__) . '/src/View/home.php';
    }
    return;
}

require dirname(__DIR__) . '/src/Infrastructure/Database.php';

try {
    $connection = Database::connect();
    $ready = (int) $connection->query('SELECT 1')->fetchColumn() === 1;
} catch (RuntimeException) {
    $ready = false;
}

$status = $ready ? 'ok' : 'unavailable';
http_response_code($ready ? 200 : 503);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($method === 'GET') {
    echo json_encode(['status' => $status, 'database' => $status], JSON_THROW_ON_ERROR);
}
