<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\HttpException;
use PDOException;

final class DepartmentRepository extends Repository
{
    /** @return list<array<string, mixed>> Departamentos publicados con sus programas activos. */
    public function listPublished(): array
    {
        $departments = $this->db->all('SELECT id, nombre, descripcion FROM departamentos WHERE publicado = TRUE ORDER BY nombre');
        $programs = self::groupBy($this->db->all(
            'SELECT dp.departamento_id, p.id, p.nombre, p.categoria
             FROM departamento_programa AS dp
             JOIN programas AS p ON p.id = dp.programa_id AND p.activo = TRUE
             ORDER BY p.nombre'
        ), 'departamento_id');

        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'description' => $row['descripcion'],
            'programs' => array_map(static fn (array $p) => [
                'id' => (int) $p['id'],
                'name' => $p['nombre'],
                'category' => $p['categoria'],
            ], $programs[(int) $row['id']] ?? []),
        ], $departments);
    }

    /** @return array<string, mixed> */
    private function serializeAdmin(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'description' => $row['descripcion'],
            'published' => (bool) $row['publicado'],
            'program_ids' => array_map('intval', array_column(
                $this->db->all('SELECT programa_id FROM departamento_programa WHERE departamento_id = :id ORDER BY programa_id', ['id' => (int) $row['id']]),
                'programa_id'
            )),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function listAll(): array
    {
        return array_map(
            fn (array $row) => $this->serializeAdmin($row),
            $this->db->all('SELECT * FROM departamentos ORDER BY nombre')
        );
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM departamentos WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Departamento no encontrado.');
        }

        return $this->serializeAdmin($row);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->guardDuplicate(fn () => $this->db->transaction(function () use ($data): int {
            $id = $this->db->insert(
                'INSERT INTO departamentos (nombre, descripcion, publicado) VALUES (:nombre, :descripcion, :publicado)',
                [
                    'nombre' => $data['name'],
                    'descripcion' => $data['description'] ?? null,
                    'publicado' => $data['published'] ?? true,
                ]
            );
            $this->syncPrograms($id, $data);

            return $id;
        }));
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->find($id);
        $this->guardDuplicate(fn () => $this->db->transaction(function () use ($id, $data): void {
            [$set, $params] = $this->setClause($data, [
                'name' => 'nombre',
                'description' => 'descripcion',
                'published' => 'publicado',
            ]);
            if ($set !== '') {
                $params['id'] = $id;
                $this->db->run("UPDATE departamentos SET {$set} WHERE id = :id", $params);
            }
            $this->syncPrograms($id, $data);
        }));
    }

    public function delete(int $id): void
    {
        $this->find($id);
        $this->db->transaction(function () use ($id): void {
            $this->db->run('DELETE FROM departamento_programa WHERE departamento_id = :id', ['id' => $id]);
            $this->db->run('DELETE FROM departamentos WHERE id = :id', ['id' => $id]);
        });
    }

    /** @param array<string, mixed> $data */
    private function syncPrograms(int $id, array $data): void
    {
        if (!array_key_exists('program_ids', $data)) {
            return;
        }

        $this->db->run('DELETE FROM departamento_programa WHERE departamento_id = :id', ['id' => $id]);
        foreach ($data['program_ids'] as $programId) {
            $this->db->run(
                'INSERT INTO departamento_programa (departamento_id, programa_id) VALUES (:departamento, :programa)',
                ['departamento' => $id, 'programa' => $programId]
            );
        }
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function guardDuplicate(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (PDOException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062) {
                throw HttpException::conflict('Ya existe un departamento con ese nombre.');
            }
            throw $exception;
        }
    }

    /** @param list<int> $ids */
    public function assertExist(array $ids): void
    {
        $this->assertIdsExist('departamentos', $ids, 'department_ids');
    }
}
