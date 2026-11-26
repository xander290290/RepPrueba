<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Registro de auditoría del backoffice. Guarda qué se hizo, quién y sobre qué
 * recurso; nunca contraseñas, tokens ni el cuerpo de las peticiones.
 */
final class AuditRepository extends Repository
{
    public function record(string $action, string $outcome, ?int $actorId, ?string $resource, ?string $resourceId): void
    {
        $this->db->run(
            'INSERT INTO auditoria_backoffice (accion, resultado, actor_id, recurso, recurso_id, ocurrida_en)
             VALUES (:accion, :resultado, :actor, :recurso, :recurso_id, UTC_TIMESTAMP())',
            [
                'accion' => $action,
                'resultado' => $outcome,
                'actor' => $actorId,
                'recurso' => $resource,
                'recurso_id' => $resourceId,
            ]
        );
    }

    /** @return array{items: list<array<string, mixed>>, limit: int, offset: int, total: int} */
    public function list(int $limit, int $offset, ?string $action = null): array
    {
        $where = $action === null ? '' : 'WHERE a.accion = :accion';
        $params = $action === null ? [] : ['accion' => $action];

        $total = (int) $this->db->value("SELECT COUNT(*) FROM auditoria_backoffice AS a {$where}", $params);
        $rows = $this->db->all(
            "SELECT a.id, a.accion, a.resultado, a.actor_id, u.email AS actor_email,
                    a.recurso, a.recurso_id, a.ocurrida_en
             FROM auditoria_backoffice AS a
             LEFT JOIN usuarios_backoffice AS u ON u.id = a.actor_id
             {$where}
             ORDER BY a.ocurrida_en DESC, a.id DESC
             LIMIT :limit OFFSET :offset",
            $params + ['limit' => $limit, 'offset' => $offset]
        );

        $items = array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'action' => $row['accion'],
            'outcome' => $row['resultado'],
            'actor_id' => $row['actor_id'] === null ? null : (int) $row['actor_id'],
            'actor_email' => $row['actor_email'],
            'resource' => $row['recurso'],
            'resource_id' => $row['recurso_id'],
            'occurred_at' => Database::isoDate($row['ocurrida_en']),
        ], $rows);

        return ['items' => $items, 'limit' => $limit, 'offset' => $offset, 'total' => $total];
    }
}
