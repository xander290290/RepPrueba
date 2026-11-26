<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\HttpException;

/** Base común de los repositorios: acceso a la base de datos y utilidades. */
abstract class Repository
{
    public function __construct(protected Database $db)
    {
    }

    /**
     * Comprueba que todos los identificadores existen en la tabla indicada.
     * Se usa antes de guardar relaciones N:M para devolver un 422 claro en
     * lugar de un error de clave foránea.
     *
     * @param list<int> $ids
     */
    protected function assertIdsExist(string $table, array $ids, string $field): void
    {
        if ($ids === []) {
            return;
        }

        $placeholders = implode(', ', array_fill(0, count($ids), '?'));
        $found = (int) $this->db->value("SELECT COUNT(*) FROM {$table} WHERE id IN ({$placeholders})", $ids);
        if ($found !== count($ids)) {
            throw HttpException::validation([$field => 'Alguno de los identificadores no existe.']);
        }
    }

    /**
     * Construye "SET a = :a, b = :b" a partir de un mapa campo de API => columna.
     *
     * @param array<string, mixed> $data Datos ya validados.
     * @param array<string, string> $columns
     * @return array{0: string, 1: array<string, mixed>}
     */
    protected function setClause(array $data, array $columns): array
    {
        $sets = [];
        $params = [];
        foreach ($columns as $field => $column) {
            if (array_key_exists($field, $data)) {
                $sets[] = "{$column} = :{$column}";
                $params[$column] = $data[$field];
            }
        }

        return [implode(', ', $sets), $params];
    }

    /**
     * Agrupa filas hijas por una columna (para montar relaciones 1:N y N:M).
     *
     * @param list<array<string, mixed>> $rows
     * @return array<int, list<array<string, mixed>>>
     */
    protected static function groupBy(array $rows, string $column): array
    {
        $grouped = [];
        foreach ($rows as $row) {
            $key = (int) $row[$column];
            unset($row[$column]);
            $grouped[$key][] = $row;
        }

        return $grouped;
    }

    /** @param list<int> $ids */
    protected static function placeholders(array $ids): string
    {
        return implode(', ', array_fill(0, max(count($ids), 1), '?'));
    }
}
