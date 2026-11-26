<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\HttpException;

/** Planes y programas del centro, con documentos y departamentos (N:M). */
final class ProgramRepository extends Repository
{
    /** @return array<string, mixed> */
    private static function serialize(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'category' => $row['categoria'],
            'description' => $row['descripcion'],
        ];
    }

    // Lectura pública -------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function listActive(?string $category): array
    {
        $where = 'activo = TRUE';
        $params = [];
        if ($category !== null) {
            $where .= ' AND categoria = :categoria';
            $params['categoria'] = $category;
        }

        $rows = $this->db->all("SELECT * FROM programas WHERE {$where} ORDER BY categoria, nombre, id", $params);

        return array_map([self::class, 'serialize'], $rows);
    }

    /** @return array<string, mixed> Detalle con documentos publicados y departamentos publicados. */
    public function findActive(int $id): array
    {
        $row = $this->db->one('SELECT * FROM programas WHERE id = :id AND activo = TRUE', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Programa no encontrado.');
        }

        $program = self::serialize($row);
        $program['documents'] = array_map(
            [DocumentRepository::class, 'serializePublic'],
            $this->db->all(
                'SELECT d.* FROM documentos AS d
                 JOIN programa_documentos AS pd ON pd.documento_id = d.id
                 WHERE pd.programa_id = :id AND d.publicado = TRUE
                 ORDER BY d.nombre, d.id',
                ['id' => $id]
            )
        );
        $program['departments'] = array_map(
            static fn (array $dep) => ['id' => (int) $dep['id'], 'name' => $dep['nombre']],
            $this->db->all(
                'SELECT dep.id, dep.nombre FROM departamentos AS dep
                 JOIN departamento_programa AS dp ON dp.departamento_id = dep.id
                 WHERE dp.programa_id = :id AND dep.publicado = TRUE
                 ORDER BY dep.nombre',
                ['id' => $id]
            )
        );

        return $program;
    }

    // Backoffice ------------------------------------------------------------

    /** @return array<string, mixed> */
    private function serializeAdmin(array $row): array
    {
        $id = (int) $row['id'];
        $program = self::serialize($row);
        $program['active'] = (bool) $row['activo'];
        $program['document_ids'] = array_map('intval', array_column(
            $this->db->all('SELECT documento_id FROM programa_documentos WHERE programa_id = :id ORDER BY documento_id', ['id' => $id]),
            'documento_id'
        ));
        $program['department_ids'] = array_map('intval', array_column(
            $this->db->all('SELECT departamento_id FROM departamento_programa WHERE programa_id = :id ORDER BY departamento_id', ['id' => $id]),
            'departamento_id'
        ));

        return $program;
    }

    /** @return list<array<string, mixed>> */
    public function listAll(): array
    {
        $rows = $this->db->all('SELECT * FROM programas ORDER BY categoria, nombre, id');

        return array_map(fn (array $row) => $this->serializeAdmin($row), $rows);
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM programas WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Programa no encontrado.');
        }

        return $this->serializeAdmin($row);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->db->transaction(function () use ($data): int {
            $id = $this->db->insert(
                'INSERT INTO programas (nombre, categoria, descripcion, activo) VALUES (:nombre, :categoria, :descripcion, :activo)',
                [
                    'nombre' => $data['name'],
                    'categoria' => $data['category'],
                    'descripcion' => $data['description'],
                    'activo' => $data['active'] ?? false,
                ]
            );
            $this->syncRelations($id, $data);

            return $id;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->find($id);
        $this->db->transaction(function () use ($id, $data): void {
            [$set, $params] = $this->setClause($data, [
                'name' => 'nombre',
                'category' => 'categoria',
                'description' => 'descripcion',
                'active' => 'activo',
            ]);
            if ($set !== '') {
                $params['id'] = $id;
                $this->db->run("UPDATE programas SET {$set} WHERE id = :id", $params);
            }
            $this->syncRelations($id, $data);
        });
    }

    /** Borra el programa y sus vínculos; los documentos y departamentos se conservan. */
    public function delete(int $id): void
    {
        $this->find($id);
        $this->db->transaction(function () use ($id): void {
            $this->db->run('DELETE FROM programa_documentos WHERE programa_id = :id', ['id' => $id]);
            $this->db->run('DELETE FROM departamento_programa WHERE programa_id = :id', ['id' => $id]);
            $this->db->run('DELETE FROM programas WHERE id = :id', ['id' => $id]);
        });
    }

    /** @param array<string, mixed> $data */
    private function syncRelations(int $id, array $data): void
    {
        if (array_key_exists('document_ids', $data)) {
            $this->db->run('DELETE FROM programa_documentos WHERE programa_id = :id', ['id' => $id]);
            foreach ($data['document_ids'] as $documentId) {
                $this->db->run(
                    'INSERT INTO programa_documentos (programa_id, documento_id) VALUES (:programa, :documento)',
                    ['programa' => $id, 'documento' => $documentId]
                );
            }
        }

        if (array_key_exists('department_ids', $data)) {
            $this->db->run('DELETE FROM departamento_programa WHERE programa_id = :id', ['id' => $id]);
            foreach ($data['department_ids'] as $departmentId) {
                $this->db->run(
                    'INSERT INTO departamento_programa (departamento_id, programa_id) VALUES (:departamento, :programa)',
                    ['departamento' => $departmentId, 'programa' => $id]
                );
            }
        }
    }

    /** @param list<int> $ids */
    public function assertExist(array $ids): void
    {
        $this->assertIdsExist('programas', $ids, 'program_ids');
    }
}
