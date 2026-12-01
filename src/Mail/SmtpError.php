<?php

declare(strict_types=1);

namespace AstraCommunity\Mail;

use RuntimeException;

final class SmtpError extends RuntimeException
{
    public function __construct(string $result, public readonly bool $retryable = true)
    {
        parent::__construct($result);
    }
}
