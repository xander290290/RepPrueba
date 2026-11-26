<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Router mínimo: asocia método y patrón de ruta a un manejador.
 *
 * Los patrones admiten parámetros con forma {nombre} (un segmento) o
 * {nombre:regex}. Si la ruta existe pero no para ese método, se responde 405
 * con la cabecera Allow.
 */
final class Router
{
    /** @var list<array{method: string, pattern: string, regex: string, handler: callable, permission: ?string}> */
    private array $routes = [];

    /**
     * @param callable(Request): Response $handler
     * @param string|null $permission null = ruta pública; '' = solo autenticación.
     */
    public function add(string $method, string $pattern, callable $handler, ?string $permission = null): void
    {
        $regex = preg_replace_callback(
            '/\{([a-z_]+)(?::([^}]+))?\}/',
            static fn (array $m) => '(?P<' . $m[1] . '>' . ($m[2] ?? '[^/]+') . ')',
            $pattern
        );

        $this->routes[] = [
            'method' => strtoupper($method),
            'pattern' => $pattern,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
            'permission' => $permission,
        ];
    }

    /**
     * @return array{handler: callable, params: array<string, string>, permission: ?string}
     * @throws HttpException 404 o 405.
     */
    public function match(string $method, string $path): array
    {
        $path = rtrim($path, '/') ?: '/';
        $allowed = [];

        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $matches) !== 1) {
                continue;
            }

            if ($route['method'] !== $method) {
                $allowed[] = $route['method'];
                continue;
            }

            $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);

            return [
                'handler' => $route['handler'],
                'params' => $params,
                'permission' => $route['permission'],
            ];
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            throw new HttpException(405, 'Método no permitido.', [], ['Allow' => implode(', ', $allowed)]);
        }

        throw HttpException::notFound();
    }

    /** @return list<string> Métodos registrados para una ruta (para CORS). */
    public function methodsFor(string $path): array
    {
        $path = rtrim($path, '/') ?: '/';
        $methods = [];
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path) === 1) {
                $methods[] = $route['method'];
            }
        }

        return array_values(array_unique($methods));
    }
}
