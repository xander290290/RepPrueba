<?php
declare(strict_types=1);

/*
 * Tabla de rutas de la API.
 *
 * El cuarto argumento de add() indica el control de acceso:
 *   - sin argumento (null): ruta pública;
 *   - ''               : requiere sesión del backoffice;
 *   - un permiso       : requiere sesión y ese permiso (ver Security\Permissions).
 */

use App\Controllers\Admin;
use App\Controllers\PublicApi;
use App\Core\Application;
use App\Core\Router;
use App\Security\Permissions as P;

return static function (Router $r, Application $app): void {
    $id = '{id:[1-9][0-9]*}';

    // API pública ------------------------------------------------------------
    $pub = '/api/public/v1';
    $health = new PublicApi\HealthController($app);
    $content = new PublicApi\ContentController($app);
    $secretariat = new PublicApi\SecretariatController($app);
    $sitemap = new PublicApi\SitemapController($app);

    $r->add('GET', "{$pub}/health", [$health, 'health']);
    $r->add('GET', "{$pub}/health/database", [$health, 'database']);
    $r->add('GET', "{$pub}/pages", [$content, 'pages']);
    $r->add('GET', "{$pub}/news", [$content, 'newsList']);
    $r->add('GET', "{$pub}/news/{$id}", [$content, 'newsItem']);
    $r->add('GET', "{$pub}/documents", [$content, 'documents']);
    $r->add('GET', "{$pub}/documents/{$id}/download", [$content, 'downloadDocument']);
    $r->add('GET', "{$pub}/programs", [$content, 'programs']);
    $r->add('GET', "{$pub}/programs/{$id}", [$content, 'program']);
    $r->add('GET', "{$pub}/departments", [$content, 'departments']);
    $r->add('GET', "{$pub}/people", [$content, 'people']);
    $r->add('GET', "{$pub}/education", [$content, 'education']);
    $r->add('GET', "{$pub}/center-config", [$content, 'centerConfig']);
    $r->add('POST', "{$pub}/secretariat/requests", [$secretariat, 'create']);
    $r->add('GET', "{$pub}/sitemap.xml", [$sitemap, 'sitemap']);
    $r->add('GET', '/sitemap.xml', [$sitemap, 'sitemap']);

    // Backoffice -------------------------------------------------------------
    $adm = '/api/admin/v1';
    $auth = new Admin\AuthController($app);
    $users = new Admin\UserController($app);
    $news = new Admin\NewsController($app);
    $programs = new Admin\ProgramController($app);
    $documents = new Admin\DocumentController($app);
    $departments = new Admin\DepartmentController($app);
    $people = new Admin\PersonController($app);
    $config = new Admin\CenterConfigController($app);
    $requests = new Admin\SecretariatController($app);
    $audit = new Admin\AuditController($app);

    $r->add('POST', "{$adm}/auth/login", [$auth, 'login']);
    $r->add('POST', "{$adm}/auth/logout", [$auth, 'logout'], '');
    $r->add('GET', "{$adm}/auth/me", [$auth, 'me'], '');
    $r->add('GET', "{$adm}/roles", [$auth, 'roles'], '');

    $r->add('GET', "{$adm}/users", [$users, 'index'], P::USERS);
    $r->add('POST', "{$adm}/users", [$users, 'store'], P::USERS);
    $r->add('PATCH', "{$adm}/users/{$id}", [$users, 'update'], P::USERS);

    $crud = [
        'news' => $news,
        'programs' => $programs,
        'departments' => $departments,
        'people' => $people,
        'documents' => $documents,
    ];
    foreach ($crud as $resource => $controller) {
        $r->add('GET', "{$adm}/{$resource}", [$controller, 'index'], P::CONTENT);
        $r->add('POST', "{$adm}/{$resource}", [$controller, 'store'], P::CONTENT);
        $r->add('GET', "{$adm}/{$resource}/{$id}", [$controller, 'show'], P::CONTENT);
        $r->add('PUT', "{$adm}/{$resource}/{$id}", [$controller, 'update'], P::CONTENT);
        $r->add('DELETE', "{$adm}/{$resource}/{$id}", [$controller, 'destroy'], P::CONTENT);
    }
    $r->add('GET', "{$adm}/documents/{$id}/download", [$documents, 'download'], P::CONTENT);

    $r->add('GET', "{$adm}/center-config", [$config, 'index'], P::CONTENT);
    $r->add('PUT', "{$adm}/center-config", [$config, 'update'], P::CONTENT);
    $r->add('DELETE', "{$adm}/center-config/{key:[a-z0-9_]{1,100}}", [$config, 'destroy'], P::CONTENT);

    $r->add('GET', "{$adm}/secretariat/requests", [$requests, 'index'], P::SECRETARIAT);
    $r->add('GET', "{$adm}/secretariat/requests/{$id}", [$requests, 'show'], P::SECRETARIAT);
    $r->add('PATCH', "{$adm}/secretariat/requests/{$id}", [$requests, 'update'], P::SECRETARIAT);
    $r->add('DELETE', "{$adm}/secretariat/requests/{$id}", [$requests, 'destroy'], P::SECRETARIAT);

    $r->add('GET', "{$adm}/audit-logs", [$audit, 'index'], P::AUDIT);
};
