<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use InvalidArgumentException;

final class Message
{
    private function __construct(
        private readonly string $subject,
        private readonly string $text,
        private readonly string $html,
    ) {
    }

    public static function confirmation(string $name, string $url): self
    {
        return new self(
            'Подтверждение почты — Пульс сообщества',
            "Здравствуйте, {$name}!\n\nПодтвердите адрес электронной почты:\n{$url}\n\nСсылка действует 24 часа.",
            self::render('confirmation', ['name' => $name, 'url' => $url]),
        );
    }

    public static function announcement(string $title, string $body, string $category, string $url): self
    {
        return new self(
            $title,
            "{$category}\n\n{$title}\n\n{$body}\n\nОтписаться от этой категории:\n{$url}",
            self::render('announcement', ['title' => $title, 'body' => $body, 'category' => $category, 'url' => $url]),
        );
    }

    public function toSmtp(string $from, string $to, string $messageId): string
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $messageId) !== 1) {
            throw new InvalidArgumentException('Invalid Message-ID');
        }

        $boundary = 'astra_' . bin2hex(random_bytes(16));
        $lines = [
            "From: <{$from}>",
            "To: <{$to}>",
            'Date: ' . gmdate('D, d M Y H:i:s') . ' +0000',
            "Message-ID: <{$messageId}@astra-community.test>",
            'MIME-Version: 1.0',
            'Subject: ' . self::encodeSubject($this->subject),
            "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
            '',
        ];
        foreach (['text/plain' => $this->text, 'text/html' => $this->html] as $type => $body) {
            $lines[] = "--{$boundary}";
            $lines[] = "Content-Type: {$type}; charset=UTF-8";
            $lines[] = 'Content-Transfer-Encoding: base64';
            $lines[] = '';
            $canonicalBody = str_replace("\n", "\r\n", str_replace(["\r\n", "\r"], "\n", $body));
            $lines[] = rtrim(chunk_split(base64_encode($canonicalBody), 76, "\r\n"), "\r\n");
        }
        $lines[] = "--{$boundary}--";

        return preg_replace('/(^|\r\n)\./', '$1..', implode("\r\n", $lines));
    }

    private static function encodeSubject(string $subject): string
    {
        $subject = str_replace(["\r", "\n"], ' ', $subject);
        $characters = preg_split('//u', $subject, -1, PREG_SPLIT_NO_EMPTY);
        if ($characters === false) {
            throw new SmtpError('invalid_subject', false);
        }

        $words = [];
        $chunk = '';
        foreach ($characters as $character) {
            if (strlen($chunk) + strlen($character) > 42) {
                $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
                $chunk = '';
            }
            $chunk .= $character;
        }
        $words[] = '=?UTF-8?B?' . base64_encode($chunk) . '?=';
        return implode("\r\n ", $words);
    }

    private static function render(string $template, array $data): string
    {
        extract($data, EXTR_SKIP);
        $escape = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        ob_start();
        try {
            require dirname(__DIR__) . '/View/mail/' . $template . '.php';
            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
        }
    }
}
