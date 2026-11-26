<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Configuración de la aplicación leída de las variables de entorno.
 *
 * Los valores obligatorios se validan cuando se usan: así las rutas de salud
 * responden aunque falte, por ejemplo, la configuración de la base de datos.
 * El script bin/setup.php llama a validate() para detectar los errores antes
 * de arrancar.
 */
final class Config
{
    /** @param array<string, string|null> $values */
    private function __construct(private array $values)
    {
    }

    public static function fromEnvironment(): self
    {
        $keys = [
            'APP_ENV', 'APP_SECRET',
            'DB_HOST', 'DB_PORT', 'DB_NAME', 'DB_USER', 'DB_PASSWORD',
            'PUBLIC_SITE_URL', 'CORS_ALLOWED_ORIGINS',
            'ADMIN_SESSION_TTL_MINUTES', 'LOGIN_MAX_ATTEMPTS', 'LOGIN_LOCK_MINUTES',
            'SECRETARIAT_MAX_REQUESTS_PER_HOUR',
            'STORAGE_PATH', 'UPLOAD_MAX_BYTES',
            'INITIAL_ADMIN_EMAIL', 'INITIAL_ADMIN_NAME', 'INITIAL_ADMIN_PASSWORD',
        ];

        $values = [];
        foreach ($keys as $key) {
            $values[$key] = Env::get($key);
        }

        return new self($values);
    }

    /** @param array<string, string|null> $values */
    public static function fromArray(array $values): self
    {
        return new self($values);
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->values[$key] ?? null;

        return $value === null || $value === '' ? $default : $value;
    }

    public function environment(): string
    {
        return $this->get('APP_ENV', 'development');
    }

    public function secret(): string
    {
        $secret = $this->get('APP_SECRET', '');
        if (strlen($secret) < 32) {
            throw new RuntimeException('APP_SECRET debe tener al menos 32 caracteres.');
        }

        return $secret;
    }

    /** @return array{host: string, port: int, name: string, user: string, password: string} */
    public function database(): array
    {
        $settings = [];
        foreach (['DB_HOST', 'DB_NAME', 'DB_USER', 'DB_PASSWORD'] as $key) {
            $value = $this->get($key);
            if ($value === null) {
                throw new RuntimeException("Falta la variable de configuración {$key}.");
            }
            $settings[$key] = $value;
        }

        $port = $this->get('DB_PORT', '3306');
        if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535) {
            throw new RuntimeException('DB_PORT debe ser un puerto TCP válido.');
        }

        return [
            'host' => $settings['DB_HOST'],
            'port' => (int) $port,
            'name' => $settings['DB_NAME'],
            'user' => $settings['DB_USER'],
            'password' => $settings['DB_PASSWORD'],
        ];
    }

    public function publicSiteUrl(): string
    {
        return rtrim($this->get('PUBLIC_SITE_URL', 'http://127.0.0.1:4321'), '/');
    }

    /** @return list<string> */
    public function corsAllowedOrigins(): array
    {
        $origins = array_map('trim', explode(',', $this->get('CORS_ALLOWED_ORIGINS', '')));

        return array_values(array_filter($origins, static fn (string $origin) => $origin !== ''));
    }

    public function int(string $key, int $default, int $min = 1): int
    {
        $value = $this->get($key);
        if ($value === null) {
            return $default;
        }
        if (!preg_match('/^\d+$/', $value) || (int) $value < $min) {
            throw new RuntimeException("{$key} debe ser un número entero mayor o igual que {$min}.");
        }

        return (int) $value;
    }

    public function storagePath(): string
    {
        $path = $this->get('STORAGE_PATH', 'storage/documents');
        $isAbsolute = str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;

        return rtrim($isAbsolute ? $path : BACKEND_ROOT . '/' . $path, '/\\');
    }

    /**
     * Comprueba de una vez toda la configuración necesaria en producción.
     *
     * @throws RuntimeException con el primer problema encontrado.
     */
    public function validate(): void
    {
        $this->secret();
        $this->database();
        $this->int('ADMIN_SESSION_TTL_MINUTES', 120);
        $this->int('LOGIN_MAX_ATTEMPTS', 5);
        $this->int('LOGIN_LOCK_MINUTES', 15);
        $this->int('SECRETARIAT_MAX_REQUESTS_PER_HOUR', 5);
        $this->int('UPLOAD_MAX_BYTES', 10 * 1024 * 1024);

        $siteUrl = $this->publicSiteUrl();
        if (filter_var($siteUrl, FILTER_VALIDATE_URL) === false) {
            throw new RuntimeException('PUBLIC_SITE_URL debe ser una URL válida.');
        }
    }
}
