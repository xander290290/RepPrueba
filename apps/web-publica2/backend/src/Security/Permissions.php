<?php
declare(strict_types=1);

namespace App\Security;

/**
 * Roles del backoffice y permisos que concede cada uno.
 *
 * Los roles son fijos y se guardan como texto en usuarios_backoffice.rol.
 * '*' concede todos los permisos.
 */
final class Permissions
{
    public const CONTENT = 'contenido.gestionar';
    public const SECRETARIAT = 'solicitudes.gestionar';
    public const USERS = 'usuarios.gestionar';
    public const AUDIT = 'auditoria.ver';

    /** @var array<string, array{description: string, permissions: list<string>}> */
    public const ROLES = [
        'admin' => [
            'description' => 'Acceso total al backoffice, incluidos usuarios y auditoría.',
            'permissions' => ['*'],
        ],
        'editor' => [
            'description' => 'Gestiona noticias, programas, documentos, departamentos, personas y configuración.',
            'permissions' => [self::CONTENT],
        ],
        'secretaria' => [
            'description' => 'Gestiona las solicitudes de cita previa y trámites.',
            'permissions' => [self::SECRETARIAT],
        ],
    ];

    /** @return list<string> */
    public static function roleNames(): array
    {
        return array_keys(self::ROLES);
    }

    /** @return list<string> */
    public static function forRole(string $role): array
    {
        return self::ROLES[$role]['permissions'] ?? [];
    }

    public static function allows(string $role, string $permission): bool
    {
        $granted = self::forRole($role);

        return in_array('*', $granted, true) || in_array($permission, $granted, true);
    }
}
