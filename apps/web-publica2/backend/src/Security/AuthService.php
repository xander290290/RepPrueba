<?php
declare(strict_types=1);

namespace App\Security;

use App\Core\Config;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Repositories\AuditRepository;
use App\Repositories\UserRepository;

/**
 * Autenticación del backoffice con tokens opacos.
 *
 * Al iniciar sesión se genera un token aleatorio de 256 bits. El cliente lo
 * envía en la cabecera Authorization: Bearer <token>; en la base de datos solo
 * se guarda su SHA-256, junto con la caducidad y la fecha de revocación.
 */
final class AuthService
{
    public function __construct(
        private Database $db,
        private Config $config,
        private UserRepository $users,
        private AuditRepository $audit,
    ) {
    }

    /** HMAC con APP_SECRET: identifica correos e IP sin guardarlos en claro. */
    public function fingerprint(string $value): string
    {
        return hash_hmac('sha256', strtolower(trim($value)), $this->config->secret());
    }

    /**
     * @return array{access_token: string, token_type: string, expires_in: int, expires_at: string, user: array<string, mixed>}
     */
    public function login(string $email, string $password, string $clientIp): array
    {
        $emailHash = $this->fingerprint($email);
        $maxAttempts = $this->config->int('LOGIN_MAX_ATTEMPTS', 5);
        $lockMinutes = $this->config->int('LOGIN_LOCK_MINUTES', 15);

        $recentFailures = (int) $this->db->value(
            'SELECT COUNT(*) FROM intentos_login
             WHERE email_hash = :email AND ocurrido_en > UTC_TIMESTAMP() - INTERVAL :minutes MINUTE',
            ['email' => $emailHash, 'minutes' => $lockMinutes]
        );
        if ($recentFailures >= $maxAttempts) {
            $this->audit->record('auth.login', 'failure', null, 'usuario', null);
            throw HttpException::tooManyRequests(
                'Demasiados intentos fallidos. Inténtalo de nuevo más tarde.',
                $lockMinutes * 60
            );
        }

        $user = $this->users->findByEmail($email);
        $valid = Passwords::verify($password, $user['password_hash'] ?? Passwords::dummyHash());
        if ($user === null || !$valid || !$user['activo']) {
            $this->db->run(
                'INSERT INTO intentos_login (email_hash, ip_hash, ocurrido_en) VALUES (:email, :ip, UTC_TIMESTAMP())',
                ['email' => $emailHash, 'ip' => $this->fingerprint($clientIp)]
            );
            $this->audit->record('auth.login', 'failure', null, 'usuario', null);
            throw HttpException::unauthorized('Correo o contraseña incorrectos.');
        }

        if (password_needs_rehash($user['password_hash'], defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT)) {
            $this->users->updatePasswordHash((int) $user['id'], Passwords::hash($password));
        }

        $ttlMinutes = $this->config->int('ADMIN_SESSION_TTL_MINUTES', 120);
        $token = bin2hex(random_bytes(32));
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttlMinutes * 60);

        $this->db->transaction(function () use ($user, $token, $expiresAt, $emailHash): void {
            $this->db->run(
                'INSERT INTO sesiones_backoffice (usuario_id, token_hash, creada_en, expira_en)
                 VALUES (:user, :hash, UTC_TIMESTAMP(), :expires)',
                ['user' => (int) $user['id'], 'hash' => hash('sha256', $token), 'expires' => $expiresAt]
            );
            $this->db->run('DELETE FROM intentos_login WHERE email_hash = :email', ['email' => $emailHash]);
            $this->db->run(
                'UPDATE usuarios_backoffice SET ultimo_acceso_en = UTC_TIMESTAMP() WHERE id = :id',
                ['id' => (int) $user['id']]
            );
            // Limpieza oportunista de sesiones caducadas hace más de un día.
            $this->db->run(
                'DELETE FROM sesiones_backoffice WHERE expira_en < UTC_TIMESTAMP() - INTERVAL 1 DAY'
            );
        });

        $this->audit->record('auth.login', 'success', (int) $user['id'], 'usuario', (string) $user['id']);

        return [
            'access_token' => $token,
            'token_type' => 'bearer',
            'expires_in' => $ttlMinutes * 60,
            'expires_at' => Database::isoDate($expiresAt),
            'user' => UserRepository::serialize($user),
        ];
    }

    /**
     * Comprueba el token de la petición y devuelve el usuario.
     *
     * @return array<string, mixed>
     */
    public function authenticate(Request $request): array
    {
        $token = $request->bearerToken();
        if ($token === null) {
            throw HttpException::unauthorized();
        }

        $row = $this->db->one(
            'SELECT u.*, s.id AS session_id
             FROM sesiones_backoffice AS s
             JOIN usuarios_backoffice AS u ON u.id = s.usuario_id
             WHERE s.token_hash = :hash
               AND s.revocada_en IS NULL
               AND s.expira_en > UTC_TIMESTAMP()
               AND u.activo = TRUE',
            ['hash' => hash('sha256', $token)]
        );
        if ($row === null) {
            throw HttpException::unauthorized('Sesión no válida o caducada.');
        }

        return $row;
    }

    /** @param array<string, mixed> $user */
    public function requirePermission(array $user, string $permission): void
    {
        if (!Permissions::allows((string) $user['rol'], $permission)) {
            throw HttpException::forbidden();
        }
    }

    /** @param array<string, mixed> $user */
    public function logout(array $user): void
    {
        $this->db->run(
            'UPDATE sesiones_backoffice SET revocada_en = UTC_TIMESTAMP() WHERE id = :id',
            ['id' => (int) $user['session_id']]
        );
        $this->audit->record('auth.logout', 'success', (int) $user['id'], 'usuario', (string) $user['id']);
    }

    /** Revoca todas las sesiones de un usuario (al desactivarlo o cambiar su contraseña). */
    public function revokeAllSessions(int $userId): void
    {
        $this->db->run(
            'UPDATE sesiones_backoffice SET revocada_en = UTC_TIMESTAMP()
             WHERE usuario_id = :id AND revocada_en IS NULL',
            ['id' => $userId]
        );
    }
}
