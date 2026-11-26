<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class CenterConfigController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->centerConfig()->all());
    }

    /**
     * Crea o actualiza varias claves a la vez:
     * {"entries": [{"key": "telefono", "value": "968 00 00 00", "public": true}]}
     */
    public function update(Request $request): Response
    {
        $entries = $request->json()['entries'] ?? null;
        if (!is_array($entries) || !array_is_list($entries) || $entries === [] || count($entries) > 100) {
            throw HttpException::validation(['entries' => 'Debe ser una lista de 1 a 100 elementos.']);
        }

        $errors = [];
        $clean = [];
        foreach ($entries as $index => $entry) {
            $key = $entry['key'] ?? null;
            $value = $entry['value'] ?? null;
            $public = $entry['public'] ?? false;

            if (!is_string($key) || !preg_match('/^[a-z0-9_]{1,100}$/', $key)) {
                $errors["entries.{$index}.key"] = 'Usa de 1 a 100 caracteres: minúsculas, dígitos o "_".';
                continue;
            }
            if (!is_string($value) || mb_strlen($value) > 5000) {
                $errors["entries.{$index}.value"] = 'Debe ser un texto de hasta 5000 caracteres.';
                continue;
            }
            if (!is_bool($public)) {
                $errors["entries.{$index}.public"] = 'Debe ser true o false.';
                continue;
            }
            if ($key === 'redes_sociales' && !is_array(json_decode($value, true))) {
                $errors["entries.{$index}.value"] = 'redes_sociales debe ser una lista JSON, por ejemplo [{"name":"Instagram","url":"https://..."}].';
                continue;
            }

            $clean[] = ['key' => $key, 'value' => trim($value), 'public' => $public];
        }
        if ($errors !== []) {
            throw HttpException::validation($errors);
        }

        $this->app->centerConfig()->upsert($clean);
        $this->audit($request, 'center_config.update', 'configuracion', implode(',', array_column($clean, 'key')) ?: null);

        return Response::json($this->app->centerConfig()->all());
    }

    public function destroy(Request $request): Response
    {
        $key = (string) $request->params['key'];
        if (!$this->app->centerConfig()->delete($key)) {
            throw HttpException::notFound('Clave de configuración no encontrada.');
        }
        $this->audit($request, 'center_config.delete', 'configuracion', $key);

        return Response::noContent();
    }
}
