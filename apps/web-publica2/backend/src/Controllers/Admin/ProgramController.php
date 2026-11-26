<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;

final class ProgramController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->programs()->listAll());
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->programs()->find($request->intParam('id')));
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request->json(), false);
        $id = $this->app->programs()->create($data);
        $this->audit($request, 'programs.create', 'programa', $id);

        return Response::json($this->app->programs()->find($id), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->programs()->update($id, $this->validate($request->json(), true));
        $this->audit($request, 'programs.update', 'programa', $id);

        return Response::json($this->app->programs()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->programs()->delete($id);
        $this->audit($request, 'programs.delete', 'programa', $id);

        return Response::noContent();
    }

    /** @return array<string, mixed> */
    private function validate(array $input, bool $partial): array
    {
        $data = (new Validator($input, $partial))
            ->string('name', 1, 200)
            ->string('category', 1, 100)
            ->string('description', 1, 20000)
            ->bool('active', required: false)
            ->idList('document_ids')
            ->idList('department_ids')
            ->validated();

        $this->app->documents()->assertExist($data['document_ids'] ?? []);
        $this->app->departments()->assertExist($data['department_ids'] ?? []);

        return $data;
    }
}
