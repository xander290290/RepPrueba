<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\HttpException;

/**
 * Personas del equipo directivo, claustro y consejo escolar. La API pública
 * solo devuelve las marcadas como publicables y únicamente nombre, apellidos,
 * tipo y cargo.
 */
final class PersonRepository extends Repository
{
    public const TYPES = ['equipo_directivo', 'claustro', 'consejo_escolar'];

    /** @return array<string, mixed> */
    private static function serialize(array $row, bool $admin = false): array
    {
        $person = [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'surname' => $row['apellidos'],
            'type' => $row['tipo'],
            'position' => $row['cargo'],
        ];
        if ($admin) {
            $person['order'] = (int) $row['orden'];
            $person['publishable'] = (bool) $row['publicable'];
        }

        return $person;
    }

    /** @return list<array<string, mixed>> */
    public function listPublishable(?string $type): array
    {
        $where = 'publicable = TRUE';
        $params = [];
        if ($type !== null) {
            $where .= ' AND tipo = :tipo';
            $params['tipo'] = $type;
        }

        $rows = $this->db->all("SELECT * FROM personas WHERE {$where} ORDER BY tipo, orden, apellidos, nombre", $params);

        return array_map(static fn (array $row) => self::serialize($row), $rows);
    }

    /** @return list<array<string, mixed>> */
    public function listAll(?string $type): array
    {
        $where = $type === null ? '' : 'WHERE tipo = :tipo';
        $params = $type === null ? [] : ['tipo' => $type];
        $rows = $this->db->all("SELECT * FROM personas {$where} ORDER BY tipo, orden, apellidos, nombre", $params);

        return array_map(static fn (array $row) => self::serialize($row, true), $rows);
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM personas WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Persona no encontrada.');
        }

        return self::serialize($row, true);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO personas (nombre, apellidos, tipo, cargo, orden, publicable)
             VALUES (:nombre, :apellidos, :tipo, :cargo, :orden, :publicable)',
            [
                'nombre' => $data['name'],
                'apellidos' => $data['surname'],
                'tipo' => $data['type'],
                'cargo' => $data['position'] ?? null,
                'orden' => $data['order'] ?? 0,
                'publicable' => $data['publishable'] ?? false,
            ]
        );
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        $this->find($id);
        [$set, $params] = $this->setClause($data, [
            'name' => 'nombre',
            'surname' => 'apellidos',
            'type' => 'tipo',
            'position' => 'cargo',
            'order' => 'orden',
            'publishable' => 'publicable',
        ]);
        if ($set === '') {
            return;
        }

        $params['id'] = $id;
        $this->db->run("UPDATE personas SET {$set} WHERE id = :id", $params);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        $this->db->run('DELETE FROM personas WHERE id = :id', ['id' => $id]);
    }
}
