<?php

declare(strict_types=1);

namespace AstraCommunity\Infrastructure;

use PDO;
use RuntimeException;

final class Database
{
    public static function connect(): PDO
    {
        $host = self::requiredSetting('DB_HOST');
        $port = self::requiredSetting('DB_PORT');
        $name = self::requiredSetting('DB_NAME');
        $user = self::requiredSetting('DB_USER');
        $password = self::requiredSetting('DB_PASSWORD');

        return new PDO(
            "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
            $user,
            $password,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_TIMEOUT => 2,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ],
        );
    }

    private static function requiredSetting(string $name): string
    {
        $value = getenv($name);
        if ($value === false || $value === '') {
            throw new RuntimeException("Missing database setting: {$name}");
        }

        return $value;
    }
}
