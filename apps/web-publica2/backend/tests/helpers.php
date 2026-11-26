<?php
declare(strict_types=1);

use App\Core\Application;
use App\Core\Config;
use App\Core\Request;
use App\Core\Response;

function assert_same(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(trim($message . ' Esperado: ' . var_export($expected, true) . ' | Obtenido: ' . var_export($actual, true)));
    }
}

function assert_true(bool $condition, string $message = 'Se esperaba una condición verdadera.'): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

/** Comprueba que $callback lanza una excepción del tipo indicado y la devuelve. */
function assert_throws(string $class, callable $callback): Throwable
{
    try {
        $callback();
    } catch (Throwable $exception) {
        if (!$exception instanceof $class) {
            throw new RuntimeException("Se esperaba {$class} y se lanzó " . $exception::class . ': ' . $exception->getMessage());
        }

        return $exception;
    }

    throw new RuntimeException("Se esperaba la excepción {$class}.");
}

/**
 * Aplicación de prueba SIN base de datos: la configuración de MySQL apunta a
 * un puerto cerrado, así que cualquier acceso a datos devuelve 503.
 *
 * @param array<string, string|null> $overrides
 */
function test_app(array $overrides = []): Application
{
    $config = Config::fromArray($overrides + [
        'APP_ENV' => 'test',
        'APP_SECRET' => 'clave-solo-para-pruebas-con-32-caracteres-o-mas',
        'DB_HOST' => '127.0.0.1',
        'DB_PORT' => '1',
        'DB_NAME' => 'no_existe',
        'DB_USER' => 'nadie',
        'DB_PASSWORD' => 'nada',
        'CORS_ALLOWED_ORIGINS' => 'http://localhost:5174',
    ]);
    $app = new Application($config);
    $app->logger = static function (string $message): void {
        // Las pruebas provocan errores a propósito: no ensuciar la salida.
    };

    return $app;
}

/** @param array<string, string> $headers */
function call(string $method, string $path, array $query = [], mixed $json = null, array $headers = [], ?Application $app = null): Response
{
    return ($app ?? test_app())->handle(Request::create($method, $path, $query, $json, $headers));
}
