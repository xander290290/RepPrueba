<?php
declare(strict_types=1);

// Pruebas del comportamiento HTTP de la API que no necesitan base de datos.

return [
    'health responde 200' => function (): void {
        $response = call('GET', '/api/public/v1/health');
        assert_same(200, $response->status);
        assert_same(['status' => 'ok', 'service' => 'web-publica2-api'], $response->data());
        assert_same('nosniff', $response->headers['X-Content-Type-Options']);
    },

    'health/database responde 503 sin MySQL y sin detalles internos' => function (): void {
        $response = call('GET', '/api/public/v1/health/database');
        assert_same(503, $response->status);
        assert_same(['status' => 'error', 'database' => 'unavailable'], $response->data());
    },

    'la barra final se ignora' => function (): void {
        assert_same(200, call('GET', '/api/public/v1/health/')->status);
    },

    'ruta desconocida devuelve 404 con detail' => function (): void {
        $response = call('GET', '/api/public/v1/no-existe');
        assert_same(404, $response->status);
        assert_same(['detail' => 'Recurso no encontrado.'], $response->data());
    },

    'método incorrecto devuelve 405 con Allow' => function (): void {
        $response = call('POST', '/api/public/v1/health');
        assert_same(405, $response->status);
        assert_same('GET', $response->headers['Allow']);
    },

    'id no numérico en la ruta devuelve 404' => function (): void {
        assert_same(404, call('GET', '/api/public/v1/news/abc')->status);
        assert_same(404, call('GET', '/api/public/v1/news/0')->status);
    },

    'id demasiado largo devuelve 404 sin tocar la base de datos' => function (): void {
        assert_same(404, call('GET', '/api/public/v1/news/99999999999999999999999')->status);
    },

    'paginación no válida devuelve 422' => function (): void {
        $response = call('GET', '/api/public/v1/news', ['limit' => 'mucho']);
        assert_same(422, $response->status);
        assert_same('Parámetros de paginación no válidos.', $response->data()['detail']);
        assert_same(422, call('GET', '/api/public/v1/news', ['limit' => '101'])->status);
        assert_same(422, call('GET', '/api/public/v1/news', ['offset' => '-1'])->status);
    },

    'filtros cerrados no válidos devuelven 422' => function (): void {
        assert_same(422, call('GET', '/api/public/v1/documents', ['category' => 'secreta'])->status);
        assert_same(422, call('GET', '/api/public/v1/documents', ['page_id' => 'x'])->status);
        assert_same(422, call('GET', '/api/public/v1/people', ['type' => 'alumnado'])->status);
    },

    'lecturas con datos devuelven 503 si MySQL no está disponible' => function (): void {
        $response = call('GET', '/api/public/v1/pages');
        assert_same(503, $response->status);
        assert_same(['detail' => 'Servicio no disponible temporalmente.'], $response->data());
    },

    'solicitud de secretaría: valida antes de usar la base de datos' => function (): void {
        $response = call('POST', '/api/public/v1/secretariat/requests', json: [
            'type' => 'desconocido',
            'name' => 'A',
            'email' => 'no-es-correo',
            'message' => 'corto',
        ]);
        assert_same(422, $response->status);
        $errors = $response->data()['errors'];
        foreach (['type', 'name', 'email', 'message', 'privacy_accepted'] as $field) {
            assert_true(isset($errors[$field]), "Falta el error del campo {$field}.");
        }
    },

    'solicitud de secretaría: el campo trampa se rechaza' => function (): void {
        $response = call('POST', '/api/public/v1/secretariat/requests', json: [
            'type' => 'cita_previa',
            'name' => 'Persona de prueba',
            'email' => 'persona@example.com',
            'message' => 'Quiero pedir cita para matrícula.',
            'privacy_accepted' => true,
            'website' => 'http://spam.example',
        ]);
        assert_same(422, $response->status);
        assert_true(isset($response->data()['errors']['website']));
    },

    'solicitud de secretaría: exige JSON' => function (): void {
        $app = test_app();
        $request = new App\Core\Request('POST', '/api/public/v1/secretariat/requests', [], ['content-type' => 'text/plain'], 'hola');
        assert_same(415, $app->handle($request)->status);

        $request = new App\Core\Request('POST', '/api/public/v1/secretariat/requests', [], ['content-type' => 'application/json'], '{roto');
        assert_same(400, $app->handle($request)->status);
    },

    'backoffice sin token devuelve 401 con WWW-Authenticate' => function (): void {
        $response = call('GET', '/api/admin/v1/news');
        assert_same(401, $response->status);
        assert_same('Bearer', $response->headers['WWW-Authenticate']);
    },

    'backoffice con token mal formado devuelve 401' => function (): void {
        assert_same(401, call('GET', '/api/admin/v1/auth/me', headers: ['Authorization' => 'Bearer <script>'])->status);
        assert_same(401, call('GET', '/api/admin/v1/auth/me', headers: ['Authorization' => 'Basic abc'])->status);
    },

    'login valida el cuerpo antes de consultar' => function (): void {
        $response = call('POST', '/api/admin/v1/auth/login', json: ['email' => 'x']);
        assert_same(422, $response->status);
        assert_true(isset($response->data()['errors']['email'], $response->data()['errors']['password']));
    },

    'CORS: origen permitido recibe cabeceras y preflight 204' => function (): void {
        $response = call('OPTIONS', '/api/admin/v1/news', headers: ['Origin' => 'http://localhost:5174']);
        assert_same(204, $response->status);
        assert_same('http://localhost:5174', $response->headers['Access-Control-Allow-Origin']);
        assert_same('GET, POST, OPTIONS', $response->headers['Access-Control-Allow-Methods']);
    },

    'CORS: origen no permitido no recibe cabeceras' => function (): void {
        $response = call('GET', '/api/public/v1/health', headers: ['Origin' => 'https://otro.example']);
        assert_true(!isset($response->headers['Access-Control-Allow-Origin']));
    },

    'sitemap.xml devuelve 503 sin base de datos' => function (): void {
        assert_same(503, call('GET', '/sitemap.xml')->status);
    },
];
