<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\DocumentRepository;
use App\Services\DocumentStorage;
use Throwable;

final class DocumentController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->documents()->listAll(
            $this->enumQuery($request, 'category', DocumentRepository::CATEGORIES)
        ));
    }

    public function show(Request $request): Response
    {
        return Response::json($this->app->documents()->find($request->intParam('id')));
    }

    /**
     * Subida con multipart/form-data: campos name, category, published
     * ("true"/"false") y el fichero en "file".
     */
    public function store(Request $request): Response
    {
        $form = $request->form;
        if (isset($form['published'])) {
            $form['published'] = filter_var($form['published'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        $data = (new Validator($form))
            ->string('name', 1, 200)
            ->in('category', DocumentRepository::CATEGORIES)
            ->bool('published', required: false)
            ->validated();

        $stored = $this->app->storage()->store($request->files['file'] ?? null);
        try {
            $id = $this->app->documents()->create($data + ['published' => false] + $stored);
        } catch (Throwable $exception) {
            // Si falla el registro en la base de datos no se deja el fichero huérfano.
            $this->app->storage()->delete($stored['file']);
            throw $exception;
        }
        $this->audit($request, 'documents.create', 'documento', $id);

        return Response::json($this->app->documents()->find($id), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $this->app->documents()->findRow($id);
        $data = (new Validator($request->json(), partial: true))
            ->string('name', 1, 200)
            ->in('category', DocumentRepository::CATEGORIES)
            ->bool('published')
            ->idList('page_ids')
            ->validated();
        $this->app->pages()->assertExist($data['page_ids'] ?? []);

        $this->app->documents()->update($id, $data);
        $this->audit($request, 'documents.update', 'documento', $id);

        return Response::json($this->app->documents()->find($id));
    }

    public function destroy(Request $request): Response
    {
        $id = $request->intParam('id');
        $file = $this->app->documents()->delete($id);
        $this->app->storage()->delete($file);
        $this->audit($request, 'documents.delete', 'documento', $id);

        return Response::noContent();
    }

    /** Descarga desde el backoffice, también para documentos sin publicar. */
    public function download(Request $request): Response
    {
        $row = $this->app->documents()->findRow($request->intParam('id'));

        return Response::file(
            $this->app->storage()->path((string) $row['ruta_archivo']),
            (string) $row['mime_type'],
            $row['nombre'] . '.' . DocumentStorage::extensionFor((string) $row['mime_type'])
        );
    }
}
