<?php
declare(strict_types=1);

/*
 * Smoke test contra la API en marcha y MySQL real.
 *
 * Recorre por HTTP el flujo completo: login y permisos, CRUD del backoffice,
 * subida y descarga de un documento, publicación de noticias, contenido
 * público, sitemap y solicitudes de Secretaría. Al terminar BORRA todo lo que
 * ha creado (también si falla a mitad).
 *
 * Uso con Docker:   docker compose exec api php tests/smoke_mysql.php
 * Uso sin Docker:   php tests/smoke_mysql.php   (API en SMOKE_BASE_URL)
 *
 * Por seguridad, solo acepta bases de datos locales.
 */

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Repositories\UserRepository;

$config = Config::fromEnvironment();
$dbHost = $config->get('DB_HOST', '');
if (!in_array($dbHost, ['localhost', '127.0.0.1', 'database'], true)) {
    fwrite(STDERR, "Este smoke test solo se ejecuta contra una base de datos local (DB_HOST={$dbHost}).\n");
    exit(1);
}

$baseUrl = rtrim((string) (getenv('SMOKE_BASE_URL') ?: (is_file('/.dockerenv') ? 'http://127.0.0.1' : 'http://127.0.0.1:8090')), '/');
$db = new Database($config);
$marker = 'smoke-' . bin2hex(random_bytes(4));

/** @return array{status: int, headers: array<string, string>, body: string, json: mixed} */
function http(string $method, string $path, mixed $json = null, ?string $token = null, ?array $multipart = null): array
{
    global $baseUrl;
    $headers = ['Accept: application/json'];
    $content = '';
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
        $content = json_encode($json, JSON_THROW_ON_ERROR);
    }
    if ($multipart !== null) {
        $boundary = '----smoke' . bin2hex(random_bytes(8));
        $headers[] = "Content-Type: multipart/form-data; boundary={$boundary}";
        foreach ($multipart['fields'] as $name => $value) {
            $content .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"{$name}\"\r\n\r\n{$value}\r\n";
        }
        $file = $multipart['file'];
        $content .= "--{$boundary}\r\nContent-Disposition: form-data; name=\"file\"; filename=\"{$file['name']}\"\r\n"
            . "Content-Type: {$file['type']}\r\n\r\n{$file['content']}\r\n--{$boundary}--\r\n";
    }
    if ($token !== null) {
        $headers[] = "Authorization: Bearer {$token}";
    }

    $context = stream_context_create(['http' => [
        'method' => $method,
        'header' => implode("\r\n", $headers),
        'content' => $content,
        'ignore_errors' => true,
        'timeout' => 10,
    ]]);
    $body = @file_get_contents($baseUrl . $path, false, $context);
    if ($body === false) {
        throw new RuntimeException("No se puede conectar con la API en {$baseUrl}. ¿Está arrancada?");
    }

    $raw = function_exists('http_get_last_response_headers') ? (http_get_last_response_headers() ?? []) : ($http_response_header ?? []);
    preg_match('#^HTTP/\S+\s+(\d{3})#', (string) ($raw[0] ?? ''), $m);
    $responseHeaders = [];
    foreach (array_slice($raw, 1) as $line) {
        if (str_contains($line, ':')) {
            [$name, $value] = explode(':', $line, 2);
            $responseHeaders[strtolower(trim($name))] = trim($value);
        }
    }

    return ['status' => (int) ($m[1] ?? 0), 'headers' => $responseHeaders, 'body' => $body, 'json' => json_decode($body, true)];
}

function expect(array $response, int $status, string $what): array
{
    if ($response['status'] !== $status) {
        throw new RuntimeException("{$what}: se esperaba HTTP {$status} y llegó {$response['status']}: {$response['body']}");
    }

    return $response;
}

function check(bool $condition, string $what): void
{
    if (!$condition) {
        throw new RuntimeException("Comprobación fallida: {$what}");
    }
}

function ok(string $message): void
{
    fwrite(STDOUT, "OK  {$message}\n");
}

$startedAt = Database::now();
$previous = false; // valor de 'telefono' antes de la prueba; false = no se llegó a tocar
$created = ['users' => [],'news' => [], 'programs' => [], 'documents' => [], 'departments' => [], 'people' => [], 'requests' => [], 'emails' => []];
$exitCode = 0;

try {
    // 1. Salud y datos iniciales -------------------------------------------
    expect(http('GET', '/api/public/v1/health'), 200, 'health');
    expect(http('GET', '/api/public/v1/health/database'), 200, 'health/database');
    $pages = expect(http('GET', '/api/public/v1/pages'), 200, 'pages')['json'];
    check(in_array('inicio', array_column($pages, 'slug'), true), 'el menú inicial contiene "inicio"');
    $education = expect(http('GET', '/api/public/v1/education'), 200, 'education')['json'];
    check(in_array('ESO', array_column($education, 'name'), true), 'las enseñanzas iniciales incluyen ESO');
    $center = expect(http('GET', '/api/public/v1/center-config'), 200, 'center-config')['json'];
    check(is_string($center['name']) && is_array($center['social_links']), 'center-config tiene la forma esperada');
    ok('API, MySQL, migraciones y datos iniciales');

    // 2. Autenticación y permisos -------------------------------------------
    $adminEmail = "{$marker}-admin@example.com";
    $adminPassword = bin2hex(random_bytes(12));
    $created['emails'][] = $adminEmail;
    $created['users'][] = (new UserRepository($db))->create([
        'name' => 'Admin temporal del smoke test', 'email' => $adminEmail, 'password' => $adminPassword, 'role' => 'admin',
    ]);

    expect(http('POST', '/api/admin/v1/auth/login', ['email' => $adminEmail, 'password' => 'incorrecta']), 401, 'login con contraseña incorrecta');
    $login = expect(http('POST', '/api/admin/v1/auth/login', ['email' => $adminEmail, 'password' => $adminPassword]), 200, 'login admin')['json'];
    $admin = $login['access_token'];
    check(!isset($login['user']['password_hash']), 'el login no expone el hash');
    $me = expect(http('GET', '/api/admin/v1/auth/me', null, $admin), 200, 'auth/me')['json'];
    check($me['role'] === 'admin', 'auth/me devuelve el rol admin');

    $editorEmail = "{$marker}-editor@example.com";
    $editorPassword = bin2hex(random_bytes(12));
    $created['emails'][] = $editorEmail;
    $editor = expect(http('POST', '/api/admin/v1/users', [
        'name' => 'Editor temporal', 'email' => $editorEmail, 'password' => $editorPassword, 'role' => 'editor',
    ], $admin), 201, 'alta de editor')['json'];
    $created['users'][] = $editor['id'];
    expect(http('POST', '/api/admin/v1/users', [
        'name' => 'Duplicado', 'email' => $editorEmail, 'password' => $editorPassword, 'role' => 'editor',
    ], $admin), 409, 'alta duplicada');

    $editorToken = expect(http('POST', '/api/admin/v1/auth/login', ['email' => $editorEmail, 'password' => $editorPassword]), 200, 'login editor')['json']['access_token'];
    expect(http('GET', '/api/admin/v1/users', null, $editorToken), 403, 'editor no gestiona usuarios');
    expect(http('GET', '/api/admin/v1/secretariat/requests', null, $editorToken), 403, 'editor no ve solicitudes');
    expect(http('GET', '/api/admin/v1/news', null, $editorToken), 200, 'editor gestiona noticias');
    ok('Login, sesiones, roles y permisos');

    // 3. Departamento, documento y programa ---------------------------------
    $department = expect(http('POST', '/api/admin/v1/departments', [
        'name' => "Departamento {$marker}", 'description' => 'Prueba', 'published' => true,
    ], $editorToken), 201, 'alta de departamento')['json'];
    $created['departments'][] = $department['id'];

    $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    $document = expect(http('POST', '/api/admin/v1/documents', null, $editorToken, [
        'fields' => ['name' => "Documento {$marker}", 'category' => 'programa', 'published' => 'true'],
        'file' => ['name' => 'prueba.pdf', 'type' => 'application/pdf', 'content' => $pdf],
    ]), 201, 'subida de documento')['json'];
    $created['documents'][] = $document['id'];
    check($document['mime_type'] === 'application/pdf' && $document['published'] === true, 'documento guardado como PDF publicado');

    expect(http('POST', '/api/admin/v1/documents', null, $editorToken, [
        'fields' => ['name' => 'Script', 'category' => 'programa'],
        'file' => ['name' => 'x.php', 'type' => 'application/pdf', 'content' => "<?php echo 1;"],
    ]), 415, 'se rechaza un fichero que no es un tipo permitido');

    $program = expect(http('POST', '/api/admin/v1/programs', [
        'name' => "Programa {$marker}", 'category' => 'Programas educativos', 'description' => 'Descripción de prueba',
        'active' => true, 'document_ids' => [$document['id']], 'department_ids' => [$department['id']],
    ], $editorToken), 201, 'alta de programa')['json'];
    $created['programs'][] = $program['id'];
    expect(http('POST', '/api/admin/v1/programs', [
        'name' => 'X', 'category' => 'Y', 'description' => 'Z', 'document_ids' => [999999999],
    ], $editorToken), 422, 'programa con documento inexistente');

    $public = expect(http('GET', '/api/public/v1/programs/' . $program['id']), 200, 'detalle público del programa')['json'];
    check($public['documents'][0]['id'] === $document['id'], 'el programa público incluye su documento');
    check($public['departments'][0]['id'] === $department['id'], 'el programa público incluye su departamento');
    $departments = expect(http('GET', '/api/public/v1/departments'), 200, 'departamentos públicos')['json'];
    check(in_array($department['id'], array_column($departments, 'id'), true), 'el departamento aparece en la web');
    $documents = expect(http('GET', '/api/public/v1/documents?program_id=' . $program['id']), 200, 'documentos del programa')['json'];
    check(count($documents) === 1, 'filtro program_id de documentos');

    $download = expect(http('GET', $documents[0]['download_url']), 200, 'descarga pública');
    check($download['body'] === $pdf, 'el fichero descargado es idéntico al subido');
    check(str_starts_with($download['headers']['content-type'] ?? '', 'application/pdf'), 'Content-Type de la descarga');
    check(str_contains($download['headers']['content-disposition'] ?? '', 'attachment'), 'Content-Disposition de la descarga');

    expect(http('DELETE', '/api/admin/v1/documents/' . $document['id'], null, $editorToken), 409, 'no se borra un documento adjunto a un programa');
    expect(http('PUT', '/api/admin/v1/programs/' . $program['id'], ['active' => false], $editorToken), 200, 'desactivar programa');
    expect(http('GET', '/api/public/v1/programs/' . $program['id']), 404, 'programa inactivo oculto en la web');
    expect(http('PUT', '/api/admin/v1/documents/' . $document['id'], ['published' => false], $editorToken), 200, 'despublicar documento');
    expect(http('GET', $documents[0]['download_url']), 404, 'documento no publicado sin descarga pública');
    ok('Departamentos, documentos (subida y descarga) y programas');

    // 4. Noticias -----------------------------------------------------------
    $news = expect(http('POST', '/api/admin/v1/news', [
        'title' => "Noticia {$marker}", 'summary' => 'Resumen', 'body' => 'Cuerpo de la noticia', 'status' => 'borrador',
    ], $editorToken), 201, 'alta de noticia en borrador')['json'];
    $created['news'][] = $news['id'];
    check($news['published_at'] === null, 'un borrador no tiene fecha de publicación');
    expect(http('GET', '/api/public/v1/news/' . $news['id']), 404, 'borrador oculto en la web');

    $published = expect(http('PUT', '/api/admin/v1/news/' . $news['id'], ['status' => 'publicada'], $editorToken), 200, 'publicar noticia')['json'];
    check($published['published_at'] !== null, 'al publicar se asigna fecha');
    $item = expect(http('GET', '/api/public/v1/news/' . $news['id']), 200, 'noticia publicada visible')['json'];
    check($item['body'] === 'Cuerpo de la noticia', 'la noticia pública incluye el cuerpo');
    $list = expect(http('GET', '/api/public/v1/news?limit=100'), 200, 'listado de noticias')['json'];
    check(in_array($news['id'], array_column($list['items'], 'id'), true), 'la noticia aparece en el listado');

    $sitemap = expect(http('GET', '/sitemap.xml'), 200, 'sitemap.xml');
    check(str_contains($sitemap['body'], '/noticias/' . $news['id'] . '/'), 'el sitemap incluye la noticia');
    check(simplexml_load_string($sitemap['body']) !== false, 'el sitemap es XML válido');

    $future = gmdate('Y-m-d\TH:i:s\Z', time() + 86400);
    expect(http('PUT', '/api/admin/v1/news/' . $news['id'], ['published_at' => $future], $editorToken), 200, 'programar noticia');
    expect(http('GET', '/api/public/v1/news/' . $news['id']), 404, 'noticia con fecha futura oculta');
    ok('Noticias: borrador, publicación, programación y sitemap');

    // 5. Personas y configuración -----------------------------------------
    $person = expect(http('POST', '/api/admin/v1/people', [
        'name' => 'Persona', 'surname' => $marker, 'type' => 'equipo_directivo', 'position' => 'Dirección',
    ], $editorToken), 201, 'alta de persona')['json'];
    $created['people'][] = $person['id'];
    $people = expect(http('GET', '/api/public/v1/people?type=equipo_directivo'), 200, 'personas públicas')['json'];
    check(!in_array($person['id'], array_column($people, 'id'), true), 'una persona no publicable no aparece');
    expect(http('PUT', '/api/admin/v1/people/' . $person['id'], ['publishable' => true], $editorToken), 200, 'autorizar publicación');
    $people = expect(http('GET', '/api/public/v1/people?type=equipo_directivo'), 200, 'personas públicas')['json'];
    check(in_array($person['id'], array_column($people, 'id'), true), 'la persona autorizada aparece');

    $configKey = 'telefono';
    $previous = $db->one('SELECT valor, publica FROM configuracion_centro WHERE clave = :c', ['c' => $configKey]);
    expect(http('PUT', '/api/admin/v1/center-config', ['entries' => [
        ['key' => $configKey, 'value' => '968 000 000', 'public' => true],
        ['key' => 'clave_interna_smoke', 'value' => 'secreto', 'public' => false],
    ]], $editorToken), 200, 'actualizar configuración');
    $center = expect(http('GET', '/api/public/v1/center-config'), 200, 'center-config')['json'];
    check($center['phone'] === '968 000 000', 'el teléfono público se muestra');
    check(!str_contains(json_encode($center), 'secreto'), 'las claves privadas no se publican');
    ok('Personas (RGPD) y configuración del centro');

    // 6. Secretaría ---------------------------------------------------------
    $request = expect(http('POST', '/api/public/v1/secretariat/requests', [
        'type' => 'cita_previa', 'name' => 'Solicitante de prueba', 'email' => "{$marker}@example.com",
        'message' => 'Solicito cita previa para matrícula.', 'privacy_accepted' => true,
    ]), 201, 'solicitud pública')['json'];
    $created['requests'][] = $request['id'];
    check($request['status'] === 'pendiente', 'la solicitud nace pendiente');

    $queue = expect(http('GET', '/api/admin/v1/secretariat/requests?status=pendiente', null, $admin), 200, 'cola de solicitudes')['json'];
    check(in_array($request['id'], array_column($queue['items'], 'id'), true), 'la solicitud está en la cola');
    expect(http('PATCH', '/api/admin/v1/secretariat/requests/' . $request['id'], ['status' => 'en_curso', 'assignee_id' => $me['id']], $admin), 200, 'pasar a en_curso');
    expect(http('PATCH', '/api/admin/v1/secretariat/requests/' . $request['id'], ['status' => 'finalizada'], $admin), 200, 'finalizar');
    expect(http('PATCH', '/api/admin/v1/secretariat/requests/' . $request['id'], ['status' => 'pendiente'], $admin), 422, 'transición no permitida');
    ok('Solicitudes de Secretaría y flujo de estados');

    // 7. Auditoría y cierre de sesión ---------------------------------------
    $audit = expect(http('GET', '/api/admin/v1/audit-logs?action=news.create', null, $admin), 200, 'auditoría')['json'];
    check(in_array((string) $news['id'], array_column($audit['items'], 'resource_id'), true), 'la auditoría registra el alta de la noticia');
    expect(http('POST', '/api/admin/v1/auth/logout', null, $admin), 200, 'logout');
    expect(http('GET', '/api/admin/v1/auth/me', null, $admin), 401, 'token revocado tras logout');
    ok('Auditoría y revocación de sesión');

    fwrite(STDOUT, "\nSmoke test completado correctamente.\n");
} catch (Throwable $exception) {
    fwrite(STDERR, "\nFALLO: {$exception->getMessage()}\n");
    $exitCode = 1;
} finally {
    // Limpieza: deja la base de datos como estaba.
    $in = static fn (array $ids) => implode(',', array_map('intval', $ids ?: [0]));
    try {
        $db->run("DELETE FROM programa_documentos WHERE programa_id IN ({$in($created['programs'])}) OR documento_id IN ({$in($created['documents'])})");
        $db->run("DELETE FROM departamento_programa WHERE programa_id IN ({$in($created['programs'])}) OR departamento_id IN ({$in($created['departments'])})");
        $db->run("DELETE FROM pagina_documentos WHERE documento_id IN ({$in($created['documents'])})");
        foreach ($db->all("SELECT ruta_archivo FROM documentos WHERE id IN ({$in($created['documents'])})") as $row) {
            @unlink($config->storagePath() . '/' . basename((string) $row['ruta_archivo']));
        }
        $db->run("DELETE FROM documentos WHERE id IN ({$in($created['documents'])})");
        $db->run("DELETE FROM programas WHERE id IN ({$in($created['programs'])})");
        $db->run("DELETE FROM departamentos WHERE id IN ({$in($created['departments'])})");
        $db->run("DELETE FROM noticias WHERE id IN ({$in($created['news'])})");
        $db->run("DELETE FROM personas WHERE id IN ({$in($created['people'])})");
        $db->run("DELETE FROM solicitudes_secretaria WHERE id IN ({$in($created['requests'])})");
        $db->run("DELETE FROM configuracion_centro WHERE clave = 'clave_interna_smoke'");
        if ($previous !== false) {
            if ($previous === null) {
                $db->run("DELETE FROM configuracion_centro WHERE clave = 'telefono'");
            } else {
                $db->run("UPDATE configuracion_centro SET valor = :v, publica = :p WHERE clave = 'telefono'", ['v' => $previous['valor'], 'p' => (int) $previous['publica']]);
            }
        }
        $db->run("DELETE FROM auditoria_backoffice WHERE actor_id IN ({$in($created['users'])})");
        // El login fallido provocado a propósito queda auditado sin actor.
        $db->run(
            "DELETE FROM auditoria_backoffice WHERE actor_id IS NULL AND accion = 'auth.login' AND resultado = 'failure' AND ocurrida_en >= :t",
            ['t' => $startedAt]
        );
        $db->run("DELETE FROM usuarios_backoffice WHERE id IN ({$in($created['users'])})");
        foreach ($created['emails'] as $email) {
            $db->run('DELETE FROM intentos_login WHERE email_hash = :h', ['h' => hash_hmac('sha256', strtolower($email), $config->secret())]);
        }
        fwrite(STDOUT, "Datos temporales eliminados.\n");
    } catch (Throwable $cleanup) {
        fwrite(STDERR, "AVISO: la limpieza no se completó: {$cleanup->getMessage()}\n");
        $exitCode = 1;
    }
}

exit($exitCode);
