<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Error que se convierte directamente en una respuesta HTTP con el formato
 * común de la API: {"detail": "..."} y, si hay errores de validación,
 * {"errors": {"campo": "mensaje"}}.
 */
class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $errors
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly int $status,
        string $detail,
        public readonly array $errors = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($detail, $status);
    }

    public static function notFound(string $detail = 'Recurso no encontrado.'): self
    {
        return new self(404, $detail);
    }

    /** @param array<string, string> $errors */
    public static function validation(array $errors, string $detail = 'Los datos enviados no son válidos.'): self
    {
        return new self(422, $detail, $errors);
    }

    public static function unauthorized(string $detail = 'No autenticado.'): self
    {
        return new self(401, $detail, [], ['WWW-Authenticate' => 'Bearer']);
    }

    public static function forbidden(string $detail = 'Permisos insuficientes.'): self
    {
        return new self(403, $detail);
    }

    public static function conflict(string $detail): self
    {
        return new self(409, $detail);
    }

    public static function tooManyRequests(string $detail, int $retryAfterSeconds): self
    {
        return new self(429, $detail, [], ['Retry-After' => (string) $retryAfterSeconds]);
    }
}
