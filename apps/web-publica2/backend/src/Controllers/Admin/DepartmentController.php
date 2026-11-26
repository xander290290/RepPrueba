<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class DepartmentController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->departments()->listAll());
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->departments()->find($request->intParam('id')));
    }

    public function store(Request $request): Response
    {
        $id = $this->app->departments()->create($this->validate($request->json(), false));
        $this->audit($request, 'departments.create', 'departamento', $id);

        return Response::json($this->app->departments()->find($id), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->departments()->update($id, $this->validate($request->json(), true));
        $this->audit($request, 'departments.update', 'departamento', $id);

        return Response::json($this->app->departments()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->departments()->delete($id);
        $this->audit($request, 'departments.delete', 'departamento', $id);

        return Response::noContent();
    }

    /** @return array<string, mixed> */
    private function validate(array $input, bool $partial): array
    {
        $data = (new Validator($input, $partial))
            ->string('name', 1, 160)
            ->string('description', 1, 20000, required: false, nullable: true)
            ->bool('published', required: false)
            ->idList('program_ids')
            ->validated();
        $this->app->programs()->assertExist($data['program_ids'] ?? []);

        return $data;
    }
}
