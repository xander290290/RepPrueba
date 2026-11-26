<?php
declare(strict_types=1);

namespace App\Repositories;

/** Enseñanzas ofertadas (ESO, Bachillerato, FP...) y sus materias optativas. */
final class EducationRepository extends Repository
{
    /** @return list<array<string, mixed>> */
    public function listWithSubjects(): array
    {
        $teachings = $this->db->all('SELECT id, nombre, descripcion FROM ensenanzas ORDER BY orden, nombre');
        $subjects = self::groupBy(
            $this->db->all('SELECT ensenanza_id, id, nombre, descripcion FROM materias_optativas ORDER BY nombre'),
            'ensenanza_id'
        );

        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'description' => $row['descripcion'],
            'subjects' => array_map(static fn (array $s) => [
                'id' => (int) $s['id'],
                'name' => $s['nombre'],
                'description' => $s['descripcion'],
            ], $subjects[(int) $row['id']] ?? []),
        ], $teachings);
    }
}
