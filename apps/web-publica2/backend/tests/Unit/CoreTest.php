<?php
declare(strict_types=1);

// Pruebas de piezas internas: router, validador, configuración, permisos,
// contraseñas, árbol del menú, sitemap y almacenamiento de documentos.

use App\Controllers\PublicApi\SitemapController;
use App\Core\Config;
use App\Core\HttpException;
use App\Core\Router;
use App\Core\Validator;
use App\Repositories\PageRepository;
use App\Security\Passwords;
use App\Security\Permissions;
use App\Services\DocumentStorage;

return [
    'router extrae parámetros con patrón' => function (): void {
        $router = new Router();
        $router->add('GET', '/items/{id:[1-9][0-9]*}/files/{name}', static fn () => null);
        $match = $router->match('GET', '/items/42/files/acta');
        assert_same(['id' => '42', 'name' => 'acta'], $match['params']);
        assert_same(null, $match['permission']);
    },

    'router distingue 404 y 405' => function (): void {
        $router = new Router();
        $router->add('GET', '/a', static fn () => null);
        $router->add('PUT', '/a', static fn () => null, 'permiso');
        assert_same(404, assert_throws(HttpException::class, fn () => $router->match('GET', '/b'))->status);
        $exception = assert_throws(HttpException::class, fn () => $router->match('DELETE', '/a'));
        assert_same(405, $exception->status);
        assert_same('GET, PUT', $exception->headers['Allow']);
        assert_same('permiso', $router->match('PUT', '/a')['permission']);
    },

    'validador limpia y acumula errores' => function (): void {
        $data = (new Validator(['title' => '  Hola  ', 'email' => 'ANA@Centro.ES', 'n' => 3]))
            ->string('title', 1, 10)
            ->email('email')
            ->int('n', 1, 5)
            ->validated();
        assert_same(['title' => 'Hola', 'email' => 'ana@centro.es', 'n' => 3], $data);

        $exception = assert_throws(HttpException::class, fn () => (new Validator(['n' => '3', 'flag' => 1]))
            ->string('title')
            ->int('n')
            ->bool('flag')
            ->validated());
        assert_same(422, $exception->status);
        assert_same(['title', 'n', 'flag'], array_keys($exception->errors));
    },

    'validador parcial ignora campos ausentes' => function (): void {
        $data = (new Validator(['name' => 'Ana'], partial: true))
            ->string('name')
            ->string('surname')
            ->validated();
        assert_same(['name' => 'Ana'], $data);
    },

    'validador de fechas normaliza a UTC' => function (): void {
        $data = (new Validator(['at' => '2026-09-15T12:00:00+02:00']))->dateTime('at')->validated();
        assert_same('2026-09-15 10:00:00', $data['at']);
        assert_throws(HttpException::class, fn () => (new Validator(['at' => '15/09/2026']))->dateTime('at')->validated());
    },

    'validador de listas de ids elimina duplicados' => function (): void {
        $data = (new Validator(['ids' => [3, 1, 3]]))->idList('ids')->validated();
        assert_same([3, 1], $data['ids']);
        assert_throws(HttpException::class, fn () => (new Validator(['ids' => [1, 'x']]))->idList('ids')->validated());
    },

    'nullable convierte cadena vacía en null' => function (): void {
        $data = (new Validator(['summary' => '   ']))->string('summary', 1, 10, required: false, nullable: true)->validated();
        assert_same(['summary' => null], $data);
    },

    'config exige APP_SECRET de 32 caracteres' => function (): void {
        assert_throws(RuntimeException::class, fn () => Config::fromArray(['APP_SECRET' => 'corta'])->secret());
        assert_throws(RuntimeException::class, fn () => Config::fromArray(['DB_HOST' => 'x'])->database());
        assert_throws(RuntimeException::class, fn () => Config::fromArray(['LOGIN_MAX_ATTEMPTS' => 'cinco'])->int('LOGIN_MAX_ATTEMPTS', 5));
        assert_same(['http://a', 'http://b'], Config::fromArray(['CORS_ALLOWED_ORIGINS' => ' http://a, ,http://b'])->corsAllowedOrigins());
    },

    'permisos por rol' => function (): void {
        assert_true(Permissions::allows('admin', Permissions::USERS));
        assert_true(Permissions::allows('editor', Permissions::CONTENT));
        assert_true(!Permissions::allows('editor', Permissions::SECRETARIAT));
        assert_true(Permissions::allows('secretaria', Permissions::SECRETARIAT));
        assert_true(!Permissions::allows('secretaria', Permissions::CONTENT));
        assert_true(!Permissions::allows('desconocido', Permissions::CONTENT));
    },

    'contraseñas: hash verificable y nunca en claro' => function (): void {
        $hash = Passwords::hash('UnaClaveSegura123!');
        assert_true($hash !== 'UnaClaveSegura123!');
        assert_true(Passwords::verify('UnaClaveSegura123!', $hash));
        assert_true(!Passwords::verify('otra', $hash));
    },

    'árbol del menú anida hijos y descarta huérfanos' => function (): void {
        $tree = PageRepository::buildTree([
            ['id' => 1, 'slug' => 'organizacion', 'titulo' => 'Organización', 'orden' => 1, 'padre_id' => null, 'parent_slug' => null],
            ['id' => 2, 'slug' => 'departamentos', 'titulo' => 'Departamentos', 'orden' => 1, 'padre_id' => 1, 'parent_slug' => 'organizacion'],
            ['id' => 3, 'slug' => 'oculta-hija', 'titulo' => 'Hija', 'orden' => 1, 'padre_id' => 99, 'parent_slug' => 'oculta'],
        ]);
        assert_same(1, count($tree));
        assert_same('departamentos', $tree[0]['children'][0]['slug']);
        assert_same([], $tree[0]['children'][0]['children']);
    },

    'sitemap escapa URLs e incluye noticias' => function (): void {
        $xml = SitemapController::build('https://centro.example', ['inicio', 'programas'], [['id' => 7, 'updated_at' => '2026-09-15']]);
        assert_true(str_contains($xml, '<loc>https://centro.example/</loc>'));
        assert_true(str_contains($xml, '<loc>https://centro.example/programas/</loc>'));
        assert_true(str_contains($xml, '<loc>https://centro.example/noticias/7/</loc><lastmod>2026-09-15</lastmod>'));
        assert_true(simplexml_load_string($xml) !== false, 'El sitemap no es XML válido.');
    },

    'almacenamiento: acepta PDF y rechaza tipos no permitidos' => function (): void {
        $dir = sys_get_temp_dir() . '/web-publica2-tests-' . bin2hex(random_bytes(4));
        $storage = new DocumentStorage($dir, 1024 * 1024);

        $pdf = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($pdf, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
        $stored = $storage->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => $pdf]);
        assert_same('application/pdf', $stored['mime_type']);
        assert_true((bool) preg_match('/^[a-f0-9]{32}\.pdf$/', $stored['file']));
        assert_true(is_file($storage->path($stored['file'])));

        $script = tempnam(sys_get_temp_dir(), 'php');
        file_put_contents($script, "<?php echo 'hola';");
        assert_same(415, assert_throws(HttpException::class, fn () => $storage->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => $script]))->status);

        assert_throws(RuntimeException::class, fn () => $storage->path('../../.env'));
        assert_same(422, assert_throws(HttpException::class, fn () => $storage->store(null))->status);

        $storage->delete($stored['file']);
        assert_true(!is_file($dir . '/' . $stored['file']));
        @unlink($pdf);
        @unlink($script);
        @rmdir($dir);
    },

    'almacenamiento: respeta el tamaño máximo' => function (): void {
        $storage = new DocumentStorage(sys_get_temp_dir(), 10);
        $file = tempnam(sys_get_temp_dir(), 'big');
        file_put_contents($file, str_repeat('x', 11));
        assert_same(413, assert_throws(HttpException::class, fn () => $storage->store(['error' => UPLOAD_ERR_OK, 'tmp_name' => $file]))->status);
        @unlink($file);
    },
];
