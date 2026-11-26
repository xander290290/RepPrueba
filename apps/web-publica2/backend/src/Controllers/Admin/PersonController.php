<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\PersonRepository;

final class PersonController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->people()->listAll(
            $this->enumQuery($request, 'type', PersonRepository::TYPES)
        ));
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->people()->find($request->intParam('id')));
    }

    public function store(Request $request): Response
    {
        $id = $this->app->people()->create($this->validate($request->json(), false));
        $this->audit($request, 'people.create', 'persona', $id);

        return Response::json($this->app->people()->find($id), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->people()->update($id, $this->validate($request->json(), true));
        $this->audit($request, 'people.update', 'persona', $id);

        return Response::json($this->app->people()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->people()->delete($id);
        $this->audit($request, 'people.delete', 'persona', $id);

        return Response::noContent();
    }

    /** @return array<string, mixed> */
    private function validate(array $input, bool $partial): array
    {
        return (new Validator($input, $partial))
            ->string('name', 1, 100)
            ->string('surname', 1, 150)
            ->in('type', PersonRepository::TYPES)
            ->string('position', 1, 160, required: false, nullable: true)
            ->int('order', 0, 10000, required: false)
            ->bool('publishable', required: false)
            ->validated();
    }
}
