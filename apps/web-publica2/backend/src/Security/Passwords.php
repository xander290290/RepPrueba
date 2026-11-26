<?php
declare(strict_types=1);

namespace App\Security;

/**
 * Hash de contraseñas con Argon2id cuando PHP lo incluye y bcrypt si no.
 * password_verify() reconoce ambos formatos, así que pueden convivir.
 */
final class Passwords
{
    public const MIN_LENGTH = 12;
    public const MAX_LENGTH = 128;

    private static function algorithm(): string|int
    {
        return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, self::algorithm());
    }

    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }

    /**
     * Hash fijo para comparar cuando el usuario no existe: así el tiempo de
     * respuesta no revela qué correos están registrados.
     */
    public static function dummyHash(): string
    {
        static $hash = null;

        return $hash ??= self::hash('usuario-inexistente-' . bin2hex(random_bytes(8)));
    }
}
