<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;

final class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        [$limit, $offset] = $request->pagination(50, 200);
        $action = $request->queryString('action');
        if ($action !== null && !preg_match('/^[a-z_]+\.[a-z_]+$/', $action)) {
            throw HttpException::validation(['action' => 'Formato esperado: recurso.accion, por ejemplo news.create.']);
        }

        return Response::json($this->app->audit()->list($limit, $offset, $action));
    }
}
