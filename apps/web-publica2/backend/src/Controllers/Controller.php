<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Application;
use App\Core\HttpException;
use App\Core\Request;

abstract class Controller
{
    public function __construct(protected Application $app)
    {
    }

    /** Registra una acción correcta del usuario autenticado en la auditoría. */
    protected function audit(Request $request, string $action, string $resource, int|string|null $resourceId): void
    {
        $this->app->audit()->record(
            $action,
            'success',
            $request->user === null ? null : (int) $request->user['id'],
            $resource,
            $resourceId === null ? null : (string) $resourceId
        );
    }

    /** Filtro opcional de la query que debe pertenecer a una lista cerrada. */
    protected function enumQuery(Request $request, string $key, array $allowed): ?string
    {
        $value = $request->queryString($key);
        if ($value !== null && !in_array($value, $allowed, true)) {
            throw HttpException::validation([$key => 'Valor no permitido. Opciones: ' . implode(', ', $allowed) . '.']);
        }

        return $value;
    }

    /** Filtro opcional de la query que debe ser un identificador positivo. */
    protected function idQuery(Request $request, string $key): ?int
    {
        $value = $request->queryString($key);
        if ($value === null) {
            return null;
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) {
            throw HttpException::validation([$key => 'Debe ser un identificador entero positivo.']);
        }

        return $id;
    }
}
