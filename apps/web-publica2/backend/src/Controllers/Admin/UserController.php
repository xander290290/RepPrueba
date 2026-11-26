<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Security\Passwords;
use App\Security\Permissions;

/** Alta y gestión de usuarios del backoffice (solo administradores). */
final class UserController extends Controller
{
    public function index(Request $request): Response
    {
        return Response::json($this->app->users()->list());
    }

    public function store(Request $request): Response
    {
        $data = (new Validator($request->json()))
            ->string('name', 1, 160)
            ->email('email')
            ->string('password', Passwords::MIN_LENGTH, Passwords::MAX_LENGTH)
            ->in('role', Permissions::roleNames())
            ->validated();

        $id = $this->app->users()->create($data);
        $this->audit($request, 'users.create', 'usuario', $id);

        return Response::json(UserRepository::serialize($this->app->users()->find($id)), 201);
    }

    public function update(Request $request): Response
    {
        $id = $request->intParam('id');
        $current = $this->app->users()->find($id);
        $data = (new Validator($request->json(), partial: true))
            ->string('name', 1, 160)
            ->in('role', Permissions::roleNames())
            ->bool('is_active')
            ->string('password', Passwords::MIN_LENGTH, Passwords::MAX_LENGTH)
            ->validated();

        $losesAdmin = $current['rol'] === 'admin' && $current['activo']
            && ((isset($data['role']) && $data['role'] !== 'admin') || ($data['is_active'] ?? true) === false);
        if ($losesAdmin && $this->app->users()->countActiveAdmins() <= 1) {
            throw HttpException::conflict('Debe quedar al menos un administrador activo.');
        }

        $this->app->db->transaction(function () use ($id, $data): void {
            $this->app->users()->update($id, $data);
            if (isset($data['password']) || ($data['is_active'] ?? true) === false) {
                $this->app->auth()->revokeAllSessions($id);
            }
        });
        $this->audit($request, 'users.update', 'usuario', $id);

        return Response::json(UserRepository::serialize($this->app->users()->find($id)));
    }
}
