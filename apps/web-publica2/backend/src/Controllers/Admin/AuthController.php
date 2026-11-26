<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\UserRepository;
use App\Security\Passwords;
use App\Security\Permissions;

final class AuthController extends Controller
{
    public function login(Request $request): Response
    {
        $data = (new Validator($request->json()))
            ->email('email')
            ->string('password', 1, Passwords::MAX_LENGTH)
            ->validated();

        return Response::json($this->app->auth()->login($data['email'], $data['password'], $request->clientIp));
    }

    public function logout(Request $request): Response
    {
        $this->app->auth()->logout($request->user);

        return Response::json(['message' => 'Sesión cerrada correctamente.']);
    }

    public function me(Request $request): Response
    {
        return Response::json(UserRepository::serialize($request->user));
    }

    public function roles(Request $request): Response
    {
        $roles = [];
        foreach (Permissions::ROLES as $name => $role) {
            $roles[] = ['name' => $name, 'description' => $role['description'], 'permissions' => $role['permissions']];
        }

        return Response::json($roles);
    }
}
