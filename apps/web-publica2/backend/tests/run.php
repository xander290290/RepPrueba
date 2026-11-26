<?php
declare(strict_types=1);

/*
 * Ejecutor de pruebas unitarias sin dependencias (no necesita Composer ni
 * PHPUnit, ni una base de datos).
 *
 * Uso: php tests/run.php
 *
 * Cada fichero tests/Unit/*Test.php devuelve un array "nombre => función".
 * Una prueba falla si lanza una excepción; usa las funciones assert_*.
 */

require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/helpers.php';

$files = glob(__DIR__ . '/Unit/*Test.php') ?: [];
sort($files);

$passed = 0;
$failures = [];
foreach ($files as $file) {
    $suite = basename($file, '.php');
    /** @var array<string, callable> $tests */
    $tests = require $file;
    foreach ($tests as $name => $test) {
        try {
            $test();
            $passed++;
            fwrite(STDOUT, '.');
        } catch (Throwable $exception) {
            $failures[] = "{$suite} > {$name}\n    " . $exception->getMessage()
                . "\n    en " . $exception->getFile() . ':' . $exception->getLine();
            fwrite(STDOUT, 'F');
        }
    }
}

fwrite(STDOUT, PHP_EOL . PHP_EOL);
foreach ($failures as $failure) {
    fwrite(STDOUT, "FALLO: {$failure}" . PHP_EOL . PHP_EOL);
}

$total = $passed + count($failures);
fwrite(STDOUT, sprintf('%d pruebas, %d correctas, %d fallidas.' . PHP_EOL, $total, $passed, count($failures)));
exit($failures === [] ? 0 : 1);
