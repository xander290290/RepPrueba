<?php
declare(strict_types=1);

/*
 * Prepara la base de datos. Se puede ejecutar tantas veces como se quiera:
 *
 *   1. Valida la configuración del .env.
 *   2. Espera a que MySQL acepte conexiones (útil al arrancar con Docker).
 *   3. Aplica, en orden, las migraciones de database/migrations que falten y
 *      las registra en la tabla schema_migrations.
 *   4. Crea el primer administrador con INITIAL_ADMIN_* si no hay usuarios.
 *
 * Uso: php bin/setup.php
 */

require __DIR__ . '/../src/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Repositories\UserRepository;
use App\Security\Passwords;

function out(string $message): void
{
    fwrite(STDOUT, $message . PHP_EOL);
}

function fail(string $message): never
{
    fwrite(STDERR, 'ERROR: ' . $message . PHP_EOL);
    exit(1);
}

/** @return list<string> Sentencias SQL de un fichero, sin comentarios. */
function sql_statements(string $sql): array
{
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
    $parts = preg_split('/;\s*(?:\r?\n|$)/', $sql) ?: [];

    return array_values(array_filter(array_map('trim', $parts), static fn (string $s) => $s !== ''));
}

$config = Config::fromEnvironment();
try {
    $config->validate();
} catch (RuntimeException $exception) {
    fail($exception->getMessage() . ' Revisa el fichero .env (plantilla: .env.example).');
}

$db = new Database($config);
$attempts = (int) (getenv('SETUP_DB_RETRIES') ?: 30);
for ($i = 1; ; $i++) {
    try {
        $db->value('SELECT 1');
        break;
    } catch (PDOException $exception) {
        if ($i >= $attempts) {
            fail('No se puede conectar con MySQL: ' . $exception->getMessage());
        }
        out("Esperando a MySQL ({$i}/{$attempts})...");
        sleep(2);
    }
}
out('Conexión con MySQL: OK');

$db->run(
    'CREATE TABLE IF NOT EXISTS schema_migrations (
        version VARCHAR(100) NOT NULL,
        aplicada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (version)
    ) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);
$applied = array_column($db->all('SELECT version FROM schema_migrations'), 'version');

$files = glob(BACKEND_ROOT . '/database/migrations/*.sql') ?: [];
sort($files, SORT_STRING);
$pending = 0;
foreach ($files as $file) {
    $version = basename($file, '.sql');
    if (in_array($version, $applied, true)) {
        continue;
    }

    out("Aplicando migración {$version}...");
    // MySQL confirma automáticamente cada CREATE TABLE, por lo que una
    // migración no puede deshacerse entera; si falla, se informa de la
    // sentencia exacta para corregirla.
    foreach (sql_statements((string) file_get_contents($file)) as $statement) {
        try {
            $db->pdo()->exec($statement);
        } catch (PDOException $exception) {
            fail("La migración {$version} ha fallado: {$exception->getMessage()}\nSentencia:\n{$statement}");
        }
    }
    $db->run('INSERT INTO schema_migrations (version, aplicada_en) VALUES (:v, UTC_TIMESTAMP())', ['v' => $version]);
    $pending++;
}
out($pending === 0 ? 'Esquema al día: no hay migraciones pendientes.' : "Migraciones aplicadas: {$pending}.");

$users = new UserRepository($db);
$email = $config->get('INITIAL_ADMIN_EMAIL');
$name = $config->get('INITIAL_ADMIN_NAME');
$password = $config->get('INITIAL_ADMIN_PASSWORD');
$credentials = [$email, $name, $password];
$filled = count(array_filter($credentials, static fn ($v) => $v !== null));

if ($filled > 0 && $filled < 3) {
    fail('Para crear el administrador inicial configura INITIAL_ADMIN_EMAIL, INITIAL_ADMIN_NAME e INITIAL_ADMIN_PASSWORD.');
}

if ($users->count() > 0) {
    out('Usuarios del backoffice: ya existen, no se crea el administrador inicial.');
} elseif ($filled === 3) {
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        fail('INITIAL_ADMIN_EMAIL no es un correo válido.');
    }
    if (strlen($password) < Passwords::MIN_LENGTH) {
        fail('INITIAL_ADMIN_PASSWORD debe tener al menos ' . Passwords::MIN_LENGTH . ' caracteres.');
    }
    $users->create(['name' => $name, 'email' => $email, 'password' => $password, 'role' => 'admin']);
    out("Administrador inicial creado: {$email}");
} else {
    out('AVISO: no hay usuarios. Rellena INITIAL_ADMIN_* en el .env y vuelve a ejecutar php bin/setup.php.');
}

out('Base de datos preparada.');
