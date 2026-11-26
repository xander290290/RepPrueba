<?php
declare(strict_types=1);

namespace App\Controllers\PublicApi;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use Throwable;

final class HealthController extends Controller
{
    public function health(Request $request): Response
    {
        return Response::json(['status' => 'ok', 'service' => 'web-publica2-api']);
    }

    /** Ejecuta SELECT 1. Los detalles del fallo solo van al log del servidor. */
    public function database(Request $request): Response
    {
        try {
            $this->app->db->value('SELECT 1');
        } catch (Throwable $exception) {
            ($this->app->logger)('[web-publica2-api] Fallo en /health/database: ' . $exception->getMessage());

            return Response::json(['status' => 'error', 'database' => 'unavailable'], 503);
        }

        return Response::json(['status' => 'ok', 'database' => 'ok']);
    }
}
