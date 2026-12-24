<?php
declare(strict_types=1);
namespace Core;

final class Csrf
{
    public static function token(): string
    {
        if (!Session::get('_csrf')) { Session::set('_csrf', bin2hex(random_bytes(32))); }
        return Session::get('_csrf');
    }

    public static function verify(?string $token): bool
    {
        $known = Session::get('_csrf');
        return is_string($known) && is_string($token) && $token !== '' && hash_equals($known, $token);
    }
}
