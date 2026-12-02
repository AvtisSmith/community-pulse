<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use InvalidArgumentException;

final class SmtpTransport
{
    private const int TIMEOUT = 4;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $from,
    ) {
        if (!in_array($host, ['mailpit', 'localhost', '127.0.0.1', '::1'], true)
            || $port < 1 || $port > 65535
            || !self::validAddress($from) || !str_ends_with($from, '.test')) {
            throw new InvalidArgumentException('Invalid local SMTP settings');
        }
    }

    public function send(string $to, string $messageId, callable $prepareMessage, callable $eligible): bool
    {
        if (!self::validAddress($to)) {
            throw new SmtpError('invalid_recipient', false);
        }

        $host = $this->host === '::1' ? '[::1]' : $this->host;
        $socket = @stream_socket_client("tcp://{$host}:{$this->port}", timeout: self::TIMEOUT);
        if ($socket === false) {
            throw new SmtpError('smtp_connect');
        }

        stream_set_timeout($socket, self::TIMEOUT);
        try {
            $this->expect($socket, 220);
            $this->command($socket, 'EHLO astra-community.test', 250);
            $this->command($socket, "MAIL FROM:<{$this->from}>", 250);
            $this->command($socket, "RCPT TO:<{$to}>", 250, 251);
            $this->command($socket, 'DATA', 354);
            $wire = $prepareMessage()->toSmtp($this->from, $to, $messageId);
            if (!$eligible()) {
                return false;
            }
            $this->write($socket, $wire . "\r\n.\r\n");
            $this->expect($socket, 250);
            @fwrite($socket, "QUIT\r\n");
            return true;
        } finally {
            fclose($socket);
        }
    }

    private static function validAddress(string $address): bool
    {
        return filter_var($address, FILTER_VALIDATE_EMAIL) !== false
            && preg_match('/[^\x21-\x7e]|[<>]/', $address) === 0;
    }

    private function command(mixed $socket, string $line, int ...$allowed): void
    {
        $this->write($socket, $line . "\r\n");
        $this->expect($socket, ...$allowed);
    }

    private function write(mixed $socket, string $data): void
    {
        $length = strlen($data);
        for ($offset = 0; $offset < $length; $offset += $written) {
            $written = @fwrite($socket, substr($data, $offset));
            if ($written === false || $written === 0) {
                throw new SmtpError('smtp_write');
            }
        }
    }

    private function expect(mixed $socket, int ...$allowed): void
    {
        $firstCode = null;
        $deadline = hrtime(true) + self::TIMEOUT * 1_000_000_000;
        for ($lineNumber = 0; $lineNumber < 32; $lineNumber++) {
            $remaining = $deadline - hrtime(true);
            if ($remaining <= 0) {
                throw new SmtpError('smtp_timeout');
            }
            $microseconds = max(1, intdiv($remaining, 1000));
            stream_set_timeout($socket, intdiv($microseconds, 1_000_000), $microseconds % 1_000_000);
            $line = @fgets($socket, 1024);
            if ($line === false) {
                throw new SmtpError(stream_get_meta_data($socket)['timed_out'] ? 'smtp_timeout' : 'smtp_read');
            }
            if (preg_match('/\A([2-5][0-5][0-9])(?:(-)[^\r\n]*| [^\r\n]*)?\r\n\z/', $line, $match) !== 1) {
                throw new SmtpError('smtp_protocol');
            }
            $code = (int) $match[1];
            $firstCode ??= $code;
            if ($firstCode !== $code) {
                throw new SmtpError('smtp_protocol');
            }
            if (($match[2] ?? '') === '-') {
                continue;
            }
            stream_set_timeout($socket, self::TIMEOUT);
            if (!in_array($code, $allowed, true)) {
                throw new SmtpError('smtp_response_' . $code, $code < 500);
            }
            return;
        }

        throw new SmtpError('smtp_protocol');
    }
}
