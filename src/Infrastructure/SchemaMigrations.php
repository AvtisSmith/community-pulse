<?php

declare(strict_types=1);

namespace AstraCommunity\Infrastructure;

use PDO;
use RuntimeException;

final class SchemaMigrations
{
    public static function read(): array
    {
        $files = glob(dirname(__DIR__, 2) . '/database/[0-9][0-9][0-9]_*.sql');
        if (!$files) {
            throw new RuntimeException('No schema migrations found.');
        }

        $migrations = [];
        foreach ($files as $file) {
            $sql = file_get_contents($file);
            if ($sql === false) {
                throw new RuntimeException('Could not read ' . basename($file));
            }
            $migrations[basename($file)] = str_replace("\r\n", "\n", $sql);
        }

        return $migrations;
    }

    public static function recorded(PDO $database): array
    {
        return $database->query('SELECT filename, checksum FROM schema_migrations')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    public static function ready(PDO $database): bool
    {
        $applied = self::recorded($database);
        foreach (self::read() as $name => $sql) {
            if (($applied[$name] ?? null) !== hash('sha256', $sql)) {
                return false;
            }
        }

        return true;
    }
}
