<?php
declare(strict_types=1);

namespace App\Controllers\PublicApi;

use App\Controllers\Controller;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Response;
use App\Core\Validator;
use App\Repositories\SecretariatRequestRepository;

/**
 * Único endpoint público de escritura: alta de solicitudes de cita previa y
 * trámites. Protecciones: validación estricta, aceptación de la política de
 * privacidad, campo trampa contra bots y límite de solicitudes por IP.
 */
final class SecretariatController extends Controller
{
    public function create(Request $request): Response
    {
        $input = $request->json();

        $validator = (new Validator($input))
            ->in('type', SecretariatRequestRepository::TYPES)
            ->string('name', 2, 160)
            ->email('email')
            ->string('phone', 6, 30, required: false, nullable: true)
            ->string('message', 10, 2000);

        if (($input['privacy_accepted'] ?? null) !== true) {
            $validator->addError('privacy_accepted', 'Debes aceptar la política de privacidad.');
        }

        $data = $validator->validated();
        if (isset($data['phone']) && !preg_match('/^\+?[0-9 ]{6,30}$/', $data['phone'])) {
            throw HttpException::validation(['phone' => 'Solo se admiten dígitos, espacios y un "+" inicial.']);
        }

        // Campo trampa: el formulario lo oculta, así que solo lo rellenan los bots.
        if (($input['website'] ?? '') !== '') {
            throw HttpException::validation(['website' => 'Solicitud no válida.']);
        }

        $ipHash = $this->app->auth()->fingerprint($request->clientIp);
        $max = $this->app->config->int('SECRETARIAT_MAX_REQUESTS_PER_HOUR', 5);
        if ($this->app->secretariat()->countRecentFromIp($ipHash) >= $max) {
            throw HttpException::tooManyRequests('Has enviado demasiadas solicitudes. Inténtalo de nuevo en una hora.', 3600);
        }

        return Response::json($this->app->secretariat()->create($data, $ipHash), 201);
    }
}
