<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Petición HTTP inmutable. Se crea desde las superglobales en producción y
 * con Request::create() en las pruebas.
 */
final class Request
{
    /** @var array<string, mixed>|null */
    private ?array $decodedJson = null;

    /** Parámetros de la ruta (por ejemplo {id}); los rellena el router. */
    public array $params = [];

    /** Usuario autenticado del backoffice; lo rellena AuthService. */
    public ?array $user = null;

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers Cabeceras con el nombre en minúsculas.
     * @param array<string, mixed> $form Campos de un formulario multipart.
     * @param array<string, array<string, mixed>> $files Ficheros en formato $_FILES.
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $form = [],
        public readonly array $files = [],
        public readonly string $clientIp = '0.0.0.0',
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        $raw = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
        foreach ($raw as $name => $value) {
            $headers[strtolower((string) $name)] = (string) $value;
        }
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$name] ??= (string) $value;
            }
        }
        if (!isset($headers['content-type']) && isset($_SERVER['CONTENT_TYPE'])) {
            $headers['content-type'] = (string) $_SERVER['CONTENT_TYPE'];
        }
        if (!isset($headers['authorization']) && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] = (string) $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

        return new self(
            strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'),
            is_string($path) ? rawurldecode($path) : '/',
            $_GET,
            $headers,
            (string) file_get_contents('php://input'),
            $_POST,
            $_FILES,
            (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'),
        );
    }

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        mixed $json = null,
        array $headers = [],
    ): self {
        $body = '';
        if ($json !== null) {
            $body = json_encode($json, JSON_THROW_ON_ERROR);
            $headers['content-type'] = 'application/json';
        }

        return new self(
            strtoupper($method),
            $path,
            $query,
            array_change_key_case($headers, CASE_LOWER),
            $body,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');
        if ($header === null || !preg_match('/^Bearer\s+([A-Za-z0-9]{20,128})$/', trim($header), $matches)) {
            return null;
        }

        return $matches[1];
    }

    /**
     * Devuelve el cuerpo JSON como array asociativo.
     *
     * @return array<string, mixed>
     */
    public function json(): array
    {
        if ($this->decodedJson !== null) {
            return $this->decodedJson;
        }

        $contentType = strtolower($this->header('content-type') ?? '');
        if (!str_starts_with($contentType, 'application/json')) {
            throw new HttpException(415, 'El cuerpo debe enviarse como application/json.');
        }

        $data = json_decode($this->body, true);
        if (!is_array($data) || array_is_list($data) && $data !== []) {
            throw new HttpException(400, 'El cuerpo de la petición no es un objeto JSON válido.');
        }

        return $this->decodedJson = $data;
    }

    public function queryString(string $key): ?string
    {
        $value = $this->query[$key] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Lee limit y offset de la query, con valores por defecto y límites.
     *
     * @return array{0: int, 1: int}
     */
    public function pagination(int $defaultLimit = 20, int $maxLimit = 100): array
    {
        $limit = $this->query['limit'] ?? $defaultLimit;
        $offset = $this->query['offset'] ?? 0;
        $limit = filter_var($limit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => $maxLimit]]);
        $offset = filter_var($offset, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        if ($limit === false || $offset === false) {
            throw HttpException::validation(
                ['limit' => "Debe estar entre 1 y {$maxLimit}.", 'offset' => 'Debe ser 0 o mayor.'],
                'Parámetros de paginación no válidos.'
            );
        }

        return [$limit, $offset];
    }

    /** Parámetro numérico de la ruta; los valores fuera de rango se tratan como inexistentes. */
    public function intParam(string $name): int
    {
        $value = (string) ($this->params[$name] ?? '');
        if (!preg_match('/^[1-9][0-9]{0,17}$/', $value)) {
            throw HttpException::notFound();
        }

        return (int) $value;
    }
}
