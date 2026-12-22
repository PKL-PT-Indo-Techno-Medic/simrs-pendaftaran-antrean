<?php

namespace App\Libraries;

class AuthContext
{
    private static ?array $currentUser = null;

    public static function setUser(array $user): void
    {
        self::$currentUser = $user;
    }

    public static function user(): ?array
    {
        return self::$currentUser;
    }

    public static function id(): ?int
    {
        return self::$currentUser ? (int) self::$currentUser['id'] : null;
    }

    public static function role(): ?string
    {
        return self::$currentUser['kode_role'] ?? null;
    }

    public static function clear(): void
    {
        self::$currentUser = null;
    }
}
