<?php
declare(strict_types=1);

namespace App\Core;

use App\Repositories\AuditRepository;
use App\Repositories\CenterConfigRepository;
use App\Repositories\DepartmentRepository;
use App\Repositories\DocumentRepository;
use App\Repositories\EducationRepository;
use App\Repositories\NewsRepository;
use App\Repositories\PageRepository;
use App\Repositories\PersonRepository;
use App\Repositories\ProgramRepository;
use App\Repositories\SecretariatRequestRepository;
use App\Repositories\UserRepository;
use App\Security\AuthService;
use App\Services\DocumentStorage;
use Closure;
use PDOException;
use RuntimeException;
use Throwable;

/**
 * Núcleo de la API: registra las rutas, autentica y autoriza las peticiones
 * del backoffice, añade cabeceras de seguridad y CORS, y convierte cualquier
 * error en una respuesta JSON con el formato {"detail": "..."}.
 *
 * También hace de contenedor sencillo: crea los repositorios y servicios la
 * primera vez que se piden.
 */
final class Application
{
    public readonly Database $db;
    private Router $router;

    /** @var array<string, object> */
    private array $services = [];

    /** @var Closure(string): void */
    public Closure $logger;

    public function __construct(public readonly Config $config, ?Database $db = null)
    {
        $this->db = $db ?? new Database($config);
        $this->logger = static function (string $message): void {
            error_log($message);
        };
        $this->router = new Router();
        (require __DIR__ . '/../routes.php')($this->router, $this);
    }

    public function handle(Request $request): Response
    {
        try {
            if ($request->method === 'OPTIONS') {
                $response = $this->preflight($request);
            } else {
                $route = $this->router->match($request->method, $request->path);
                $request->params = $route['params'];

                if ($route['permission'] !== null) {
                    $request->user = $this->auth()->authenticate($request);
                    if ($route['permission'] !== '') {
                        $this->auth()->requirePermission($request->user, $route['permission']);
                    }
                }

                $response = ($route['handler'])($request);
            }
        } catch (HttpException $exception) {
            $response = Response::error($exception->status, $exception->getMessage(), $exception->errors);
            foreach ($exception->headers as $name => $value) {
                $response->withHeader($name, $value);
            }
        } catch (PDOException | RuntimeException $exception) {
            ($this->logger)(sprintf('[web-publica2-api] %s %s: %s', $request->method, $request->path, $exception->getMessage()));
            $response = Response::error(503, 'Servicio no disponible temporalmente.');
        } catch (Throwable $exception) {
            ($this->logger)(sprintf('[web-publica2-api] Error inesperado en %s %s: %s', $request->method, $request->path, $exception));
            $response = Response::error(500, 'Error interno del servidor.');
        }

        return $this->decorate($request, $response);
    }

    private function preflight(Request $request): Response
    {
        $methods = $this->router->methodsFor($request->path);
        if ($methods === []) {
            throw HttpException::notFound();
        }

        return (new Response(204))->withHeader('Allow', implode(', ', [...$methods, 'OPTIONS']));
    }

    /** Cabeceras comunes de seguridad, caché y CORS. */
    private function decorate(Request $request, Response $response): Response
    {
        $response->headers += [
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store',
        ];

        $origin = $request->header('origin');
        if ($origin !== null && in_array($origin, $this->config->corsAllowedOrigins(), true)) {
            $response->headers['Access-Control-Allow-Origin'] = $origin;
            $response->headers['Vary'] = 'Origin';
            $response->headers['Access-Control-Allow-Headers'] = 'Authorization, Content-Type';
            $response->headers['Access-Control-Expose-Headers'] = 'Content-Disposition, Retry-After';
            $response->headers['Access-Control-Max-Age'] = '600';
            $methods = $this->router->methodsFor($request->path);
            if ($methods !== []) {
                $response->headers['Access-Control-Allow-Methods'] = implode(', ', [...$methods, 'OPTIONS']);
            }
        }

        return $response;
    }

    // Servicios ---------------------------------------------------------------

    /**
     * @template T of object
     * @param class-string<T> $class
     * @param callable(): T $factory
     * @return T
     */
    private function service(string $class, callable $factory): object
    {
        return $this->services[$class] ??= $factory();
    }

    public function users(): UserRepository
    {
        return $this->service(UserRepository::class, fn () => new UserRepository($this->db));
    }

    public function audit(): AuditRepository
    {
        return $this->service(AuditRepository::class, fn () => new AuditRepository($this->db));
    }

    public function auth(): AuthService
    {
        return $this->service(AuthService::class, fn () => new AuthService($this->db, $this->config, $this->users(), $this->audit()));
    }

    public function pages(): PageRepository
    {
        return $this->service(PageRepository::class, fn () => new PageRepository($this->db));
    }

    public function news(): NewsRepository
    {
        return $this->service(NewsRepository::class, fn () => new NewsRepository($this->db));
    }

    public function documents(): DocumentRepository
    {
        return $this->service(DocumentRepository::class, fn () => new DocumentRepository($this->db));
    }

    public function programs(): ProgramRepository
    {
        return $this->service(ProgramRepository::class, fn () => new ProgramRepository($this->db));
    }

    public function departments(): DepartmentRepository
    {
        return $this->service(DepartmentRepository::class, fn () => new DepartmentRepository($this->db));
    }

    public function people(): PersonRepository
    {
        return $this->service(PersonRepository::class, fn () => new PersonRepository($this->db));
    }

    public function education(): EducationRepository
    {
        return $this->service(EducationRepository::class, fn () => new EducationRepository($this->db));
    }

    public function centerConfig(): CenterConfigRepository
    {
        return $this->service(CenterConfigRepository::class, fn () => new CenterConfigRepository($this->db));
    }

    public function secretariat(): SecretariatRequestRepository
    {
        return $this->service(SecretariatRequestRepository::class, fn () => new SecretariatRequestRepository($this->db));
    }

    public function storage(): DocumentStorage
    {
        return $this->service(DocumentStorage::class, fn () => new DocumentStorage(
            $this->config->storagePath(),
            $this->config->int('UPLOAD_MAX_BYTES', 10 * 1024 * 1024),
        ));
    }
}
