<?php
declare(strict_types=1);

namespace TinyCat\Core\Identity;

use TinyCat\Database\Connection;

/** Validates optional account email addresses and checks uniqueness among users. */
final class Email
{
    public static function normalize(string $email): string
    {
        return strtolower(trim($email));
    }

    public static function maxLength(): int
    {
        return 254;
    }

    public static function valid(string $email): bool
    {
        return strlen($email) <= self::maxLength() && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** Returns a domain error code, or null if the address is acceptable. */
    public static function issue(string $email, ?int $ignoreId = null, bool $validate = true): ?string
    {
        $email = self::normalize($email);
        if ($email === '') {
            return null;
        }
        if ($validate && !self::valid($email)) {
            return 'email_invalid';
        }
        return self::taken($email, $ignoreId) ? 'email_taken' : null;
    }

    public static function taken(string $email, ?int $ignoreId = null): bool
    {
        $email = self::normalize($email);
        if ($email === '') {
            return false;
        }

        $params = ['email' => $email];
        $sql = 'SELECT 1 FROM users WHERE email = :email';
        if ($ignoreId !== null) {
            $sql .= ' AND id <> :id';
            $params['id'] = $ignoreId;
        }

        return (int) Connection::value($sql . ' LIMIT 1', $params) === 1;
    }
}
