<?php

declare(strict_types=1);

use AstraCommunity\Identity\Credentials;
use AstraCommunity\Infrastructure\Database;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require dirname(__DIR__) . '/src/bootstrap.php';

$email = Credentials::email((string) getenv('MODERATOR_EMAIL'));
$name = trim((string) getenv('MODERATOR_NAME'));
$password = (string) getenv('MODERATOR_PASSWORD');

if (!Credentials::validEmail($email) || !Credentials::validName($name)
    || !Credentials::validNewPassword($password)) {
    fwrite(STDERR, "Задайте корректные MODERATOR_EMAIL, MODERATOR_NAME и MODERATOR_PASSWORD (12 символов, до 72 байт).\n");
    exit(1);
}

try {
    $connection = Database::connect();
    $insert = $connection->prepare(
        "INSERT INTO users (email, display_name, password_hash, role, verified_at)
         VALUES (?, ?, ?, 'moderator', UTC_TIMESTAMP(6))"
    );
    $insert->execute([$email, $name, password_hash($password, PASSWORD_DEFAULT)]);
} catch (PDOException $error) {
    $message = (int) ($error->errorInfo[1] ?? 0) === 1062
        ? 'Учётная запись с этим адресом уже существует.'
        : 'Не удалось создать модератора. Проверьте подключение и миграции.';
    fwrite(STDERR, $message . "\n");
    exit(1);
} catch (RuntimeException) {
    fwrite(STDERR, "Не удалось создать модератора. Проверьте параметры подключения.\n");
    exit(1);
}

fwrite(STDOUT, "Учётная запись модератора создана.\n");
