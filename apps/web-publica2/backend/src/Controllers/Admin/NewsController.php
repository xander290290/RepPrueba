<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\NewsRepository;

final class NewsController extends Controller
{
    public function index(Request $request): Response
    {
        [$limit, $offset] = $request->pagination();

        return Response::json($this->app->news()->listAll(
            $limit,
            $offset,
            $this->enumQuery($request, 'status', NewsRepository::STATUSES)
        ));
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->news()->find($request->intParam('id')));
    }

    public function store(Request $request): Response
    {
        $data = $this->validate($request->json(), false);
        $data = $this->applyPublicationRules($data, null);

        $id = $this->app->news()->create($data);
        $this->audit($request, 'news.create', 'noticia', $id);

        return Response::json($this->app->news()->find($id), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $current = $this->app->news()->find($id);
        $data = $this->applyPublicationRules($this->validate($request->json(), true), $current);

        $this->app->news()->update($id, $data);
        $this->audit($request, 'news.update', 'noticia', $id);

        return Response::json($this->app->news()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->news()->delete($id);
        $this->audit($request, 'news.delete', 'noticia', $id);

        return Response::noContent();
    }

    /** @return array<string, mixed> */
    private function validate(array $input, bool $partial): array
    {
        return (new Validator($input, $partial))
            ->string('title', 1, 200)
            ->string('summary', 1, 2000, required: false, nullable: true)
            ->string('body', 1, 200000)
            ->in('status', NewsRepository::STATUSES)
            ->dateTime('published_at')
            ->validated();
    }

    /**
     * Un borrador no tiene fecha de publicación. Al publicar sin fecha se usa
     * el momento actual; una fecha futura programa la publicación.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed>|null $current
     * @return array<string, mixed>
     */
    private function applyPublicationRules(array $data, ?array $current): array
    {
        $status = $data['status'] ?? $current['status'] ?? 'borrador';
        $date = array_key_exists('published_at', $data) ? $data['published_at'] : ($current['published_at'] ?? null);

        if ($status === 'borrador') {
            $data['published_at'] = null;
        } elseif ($date === null) {
            $data['published_at'] = Database::now();
        }

        return $data;
    }
}
