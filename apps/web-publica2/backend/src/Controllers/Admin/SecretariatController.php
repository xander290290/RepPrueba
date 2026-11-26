<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\SecretariatRequestRepository;

/** Cola de gestión de las solicitudes de Secretaría. */
final class SecretariatController extends Controller
{
    public function index(Request $request): Response
    {
        [$limit, $offset] = $request->pagination(50);

        return Response::json($this->app->secretariat()->list(
            $limit,
            $offset,
            $this->enumQuery($request, 'status', SecretariatRequestRepository::STATUSES)
        ));
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->secretariat()->find($request->intParam('id')));
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $input = $request->json();
        $data = (new Validator($input, partial: true))
            ->in('status', SecretariatRequestRepository::STATUSES)
            ->string('internal_notes', 1, 5000, required: false, nullable: true)
            ->validated();

        if (array_key_exists('assignee_id', $input)) {
            $assignee = $input['assignee_id'];
            if ($assignee !== null && (!is_int($assignee) || $assignee < 1)) {
                throw HttpException::validation(['assignee_id' => 'Debe ser el id de un usuario o null.']);
            }
            if ($assignee !== null) {
                $this->app->users()->find($assignee);
            }
            $data['assignee_id'] = $assignee;
        }

        $this->app->secretariat()->update($id, $data);
        $this->audit($request, 'secretariat.update', 'solicitud', $id);

        return Response::json($this->app->secretariat()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->secretariat()->delete($id);
        $this->audit($request, 'secretariat.delete', 'solicitud', $id);

        return Response::noContent();
    }
}
