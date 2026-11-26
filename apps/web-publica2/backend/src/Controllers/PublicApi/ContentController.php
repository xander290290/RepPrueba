<?php
declare(strict_types=1);

namespace App\Controllers\PublicApi;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\DocumentRepository;
use App\Repositories\PersonRepository;
use App\Services\DocumentStorage;

/** Endpoints públicos de solo lectura: solo devuelven contenido publicado. */
final class ContentController extends Controller
{
    public function pages(Request $request): Response
    {
        return Response::json($this->app->pages()->tree());
    }

    public function newsList(Request $request): Response
    {
        [$limit, $offset] = $request->pagination();

        return Response::json($this->app->news()->listPublished($limit, $offset));
    }

    public function newsItem(Request $request): Response
    {
        return Response::json($this->app->news()->findPublished($request->intParam('id')));
    }

    public function documents(Request $request): Response
    {
        return Response::json($this->app->documents()->listPublished(
            $this->enumQuery($request, 'category', DocumentRepository::CATEGORIES),
            $this->idQuery($request, 'page_id'),
            $this->idQuery($request, 'program_id'),
        ));
    }

    public function downloadDocument(Request $request): Response
    {
        $row = $this->app->documents()->findPublishedRow($request->intParam('id'));
        $path = $this->app->storage()->path((string) $row['ruta_archivo']);
        $downloadName = $row['nombre'] . '.' . DocumentStorage::extensionFor((string) $row['mime_type']);

        return Response::file($path, (string) $row['mime_type'], $downloadName);
    }

    public function programs(Request $request): Response
    {
        $category = $request->queryString('category');
        if ($category !== null && mb_strlen($category) > 100) {
            throw HttpException::validation(['category' => 'Máximo 100 caracteres.']);
        }

        return Response::json($this->app->programs()->listActive($category));
    }

    public function program(Request $request): Response
    {
        return Response::json($this->app->programs()->findActive($request->intParam('id')));
    }

    public function departments(Request $request): Response
    {
        return Response::json($this->app->departments()->listPublished());
    }

    public function people(Request $request): Response
    {
        return Response::json($this->app->people()->listPublishable(
            $this->enumQuery($request, 'type', PersonRepository::TYPES)
        ));
    }

    public function education(Request $request): Response
    {
        return Response::json($this->app->education()->listWithSubjects());
    }

    public function centerConfig(Request $request): Response
    {
        return Response::json($this->app->centerConfig()->publicConfig());
    }
}
