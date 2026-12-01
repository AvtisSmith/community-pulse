<?php

declare(strict_types=1);

use AstraCommunity\Infrastructure\Database;
use AstraCommunity\Mail\SmtpTransport;
use AstraCommunity\Mail\Worker;

require dirname(__DIR__) . '/src/bootstrap.php';

if ($argc > 2 || ($argc === 2 && $argv[1] !== '--once')) {
    fwrite(STDERR, "Использование: php bin/worker.php [--once]\n");
    exit(2);
}

$once = $argc === 2;
$settings = static function (string $name, string $default): string {
    $value = getenv($name);
    return $value === false || $value === '' ? $default : $value;
};
$smtpPort = filter_var($settings('SMTP_PORT', '1025'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
$retrySeconds = filter_var($settings('MAIL_RETRY_SECONDS', '10'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 3600]]);
if ($smtpPort === false || $retrySeconds === false) {
    fwrite(STDERR, "Проверьте SMTP_PORT и MAIL_RETRY_SECONDS.\n");
    exit(2);
}

try {
    $transport = new SmtpTransport($settings('SMTP_HOST', 'mailpit'), $smtpPort,
        $settings('MAIL_FROM', 'announcements@astra-community.test'));
    $appUrl = $settings('APP_URL', 'http://127.0.0.1:8081');
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(2);
}

$worker = null;
do {
    try {
        $worker ??= new Worker(Database::connect(), $transport, $appUrl, $retrySeconds);
        $result = $worker->tick();
        if ($once || $result['published'] > 0 || $result['processed'] > 0 || $result['recovered'] > 0) {
            echo json_encode($result, JSON_THROW_ON_ERROR) . PHP_EOL;
        }
    } catch (InvalidArgumentException $exception) {
        fwrite(STDERR, $exception->getMessage() . PHP_EOL);
        exit(2);
    } catch (Throwable $exception) {
        fwrite(STDERR, 'Цикл обработки прерван (' . $exception::class . ' ' . $exception->getCode() . ").\n");
        if ($once) {
            exit(1);
        }
        $worker = null;
    }
    if (!$once) {
        sleep(2);
    }
} while (!$once);
