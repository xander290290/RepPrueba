<?php
declare(strict_types=1);

// Controlador frontal: toda petición HTTP entra por aquí.
// La carpeta public/ es la única expuesta por el servidor web; el código, la
// configuración y los documentos subidos quedan fuera de ella.

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Application;
use App\Core\Config;
use App\Core\Request;

$app = new Application(Config::fromEnvironment());
$app->handle(Request::fromGlobals())->send();
