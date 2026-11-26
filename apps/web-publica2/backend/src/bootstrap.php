<?php
declare(strict_types=1);

/*
 * Punto de arranque común para la API, los scripts de bin/ y las pruebas.
 * No se usa Composer: este autoloader carga las clases del espacio de nombres
 * App\ desde la carpeta src/ siguiendo la convención PSR-4.
 */

const BACKEND_ROOT = __DIR__ . '/..';

spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/' . $relative . '.php';
    if (is_file($file)) {
        require $file;
    }
});

date_default_timezone_set('UTC');

App\Core\Env::load(BACKEND_ROOT . '/.env');
