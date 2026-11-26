<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Respuesta HTTP. Puede llevar un cuerpo en memoria (JSON, XML) o la ruta de
 * un fichero que se envía al final sin cargarlo entero en memoria.
 */
final class Response
{
    /** @param array<string, string> $headers */
    public function __construct(
        public int $status = 200,
        public array $headers = [],
        public string $body = '',
        public ?string $filePath = null,
    ) {
    }

    public static function json(mixed $data, int $status = 200): self
    {
        return new self(
            $status,
            ['Content-Type' => 'application/json; charset=utf-8'],
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
    }

    public static function noContent(): self
    {
        return new self(204);
    }

    /** @param array<string, string> $errors */
    public static function error(int $status, string $detail, array $errors = []): self
    {
        $body = ['detail' => $detail];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }

        return self::json($body, $status);
    }

    public static function file(string $path, string $mimeType, string $downloadName): self
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '_', $downloadName) ?: 'documento';

        return new self(200, [
            'Content-Type' => $mimeType,
            'Content-Length' => (string) filesize($path),
            'Content-Disposition' => sprintf(
                'attachment; filename="%s"; filename*=UTF-8\'\'%s',
                $ascii,
                rawurlencode($downloadName)
            ),
        ], '', $path);
    }

    /** Decodifica el cuerpo JSON. Se usa en las pruebas. */
    public function data(): mixed
    {
        return json_decode($this->body, true);
    }

    public function withHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    public function send(): void
    {
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            header("{$name}: {$value}");
        }

        if ($this->filePath !== null) {
            readfile($this->filePath);

            return;
        }

        echo $this->body;
    }
}
