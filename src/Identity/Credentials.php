<?php

declare(strict_types=1);

namespace AstraCommunity\Identity;

final class Credentials
{
    public static function email(string $input): string
    {
        return strtolower(trim($input));
    }

    public static function validEmail(string $email): bool
    {
        return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    public static function validName(string $name): bool
    {
        return preg_match('/\A[^\p{C}]{2,80}\z/u', $name) === 1;
    }

    public static function validNewPassword(string $password): bool
    {
        return self::validLoginPassword($password) && preg_match('/\A.{12,}\z/us', $password) === 1;
    }

    public static function validLoginPassword(string $password): bool
    {
        return $password !== '' && strlen($password) <= 72 && !str_contains($password, "\0");
    }
}
