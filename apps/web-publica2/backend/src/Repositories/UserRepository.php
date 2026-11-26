<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\HttpException;
use App\Security\Passwords;
use App\Security\Permissions;
use PDOException;

final class UserRepository extends Repository
{
    /**
     * Forma pública de un usuario: nunca incluye el hash de la contraseña.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    public static function serialize(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'email' => $row['email'],
            'role' => $row['rol'],
            'permissions' => Permissions::forRole((string) $row['rol']),
            'is_active' => (bool) $row['activo'],
            'last_login_at' => Database::isoDate($row['ultimo_acceso_en']),
            'created_at' => Database::isoDate($row['creado_en']),
        ];
    }

    /** @return array<string, mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->db->one(
            'SELECT * FROM usuarios_backoffice WHERE email = :email',
            ['email' => strtolower(trim($email))]
        );
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM usuarios_backoffice WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Usuario no encontrado.');
        }

        return $row;
    }

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $rows = $this->db->all('SELECT * FROM usuarios_backoffice ORDER BY email');

        return array_map([self::class, 'serialize'], $rows);
    }

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM usuarios_backoffice');
    }

    /** @param array{name: string, email: string, password: string, role: string} $data */
    public function create(array $data): int
    {
        try {
            return $this->db->insert(
                'INSERT INTO usuarios_backoffice (nombre, email, password_hash, rol, activo, creado_en, actualizado_en)
                 VALUES (:nombre, :email, :hash, :rol, TRUE, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
                [
                    'nombre' => $data['name'],
                    'email' => strtolower($data['email']),
                    'hash' => Passwords::hash($data['password']),
                    'rol' => $data['role'],
                ]
            );
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw HttpException::conflict('Ya existe un usuario con ese correo.');
            }
            throw $exception;
        }
    }

    /** @param array<string, mixed> $data Campos validados: name, role, is_active, password. */
    public function update(int $id, array $data): void
    {
        if (isset($data['password'])) {
            $data['password_hash'] = Passwords::hash($data['password']);
        }

        [$set, $params] = $this->setClause($data, [
            'name' => 'nombre',
            'role' => 'rol',
            'is_active' => 'activo',
            'password_hash' => 'password_hash',
        ]);
        if ($set === '') {
            return;
        }

        $params['id'] = $id;
        $this->db->run("UPDATE usuarios_backoffice SET {$set}, actualizado_en = UTC_TIMESTAMP() WHERE id = :id", $params);
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        $this->db->run('UPDATE usuarios_backoffice SET password_hash = :hash WHERE id = :id', ['hash' => $hash, 'id' => $id]);
    }

    public function countActiveAdmins(): int
    {
        return (int) $this->db->value("SELECT COUNT(*) FROM usuarios_backoffice WHERE rol = 'admin' AND activo = TRUE");
    }
}
