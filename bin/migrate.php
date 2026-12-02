<?php

declare(strict_types=1);

use AstraCommunity\Infrastructure\Database;
use AstraCommunity\Infrastructure\SchemaMigrations;

require dirname(__DIR__) . '/src/bootstrap.php';

$locked = false;
$failure = false;
try {
    $database = Database::connect();
    $locked = (int) $database->query("SELECT GET_LOCK('community_schema', 30)")->fetchColumn() === 1;
    if (!$locked) {
        throw new RuntimeException('Could not acquire the schema migration lock.');
    }

    $database->exec('CREATE TABLE IF NOT EXISTS schema_migrations (
        filename VARCHAR(160) PRIMARY KEY,
        checksum CHAR(64) NOT NULL,
        applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');

    $applied = SchemaMigrations::recorded($database);
    $record = $database->prepare('INSERT INTO schema_migrations (filename, checksum) VALUES (?, ?)');
    foreach (SchemaMigrations::read() as $name => $sql) {
        $checksum = hash('sha256', $sql);
        if (isset($applied[$name])) {
            if ($applied[$name] !== $checksum) {
                throw new RuntimeException('Applied migration was changed: ' . $name);
            }
            continue;
        }

        // A migration ends each independent SQL statement with a semicolon at end of line.
        foreach (preg_split('/;[ \t]*(?:\r?\n|$)/', $sql) as $statement) {
            if (trim($statement) !== '') {
                $database->exec($statement);
            }
        }
        $record->execute([$name, $checksum]);
        fwrite(STDOUT, "Applied {$name}\n");
    }
    fwrite(STDOUT, "Schema is up to date.\n");
} catch (Throwable $error) {
    fwrite(STDERR, "Migration failed: {$error->getMessage()}\n");
    $failure = true;
} finally {
    if ($locked) {
        $database->query("SELECT RELEASE_LOCK('community_schema')");
    }
}

exit($failure ? 1 : 0);
