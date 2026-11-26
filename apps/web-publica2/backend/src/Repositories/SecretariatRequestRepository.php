<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Solicitudes de cita previa y trámites. Sigue el patrón de "ticket" de la
 * intranet: tipo, datos del solicitante, responsable asignado y estado
 * (pendiente → en_curso → finalizada).
 */
final class SecretariatRequestRepository extends Repository
{
    public const TYPES = ['cita_previa', 'matricula', 'certificado', 'otro_tramite'];
    public const STATUSES = ['pendiente', 'en_curso', 'finalizada'];

    /** Transiciones de estado permitidas. */
    public const TRANSITIONS = [
        'pendiente' => ['en_curso', 'finalizada'],
        'en_curso' => ['pendiente', 'finalizada'],
        'finalizada' => ['en_curso'],
    ];

    /** @return array<string, mixed> */
    private static function serialize(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'type' => $row['tipo'],
            'name' => $row['nombre_solicitante'],
            'email' => $row['email'],
            'phone' => $row['telefono'],
            'message' => $row['mensaje'],
            'status' => $row['estado'],
            'assignee_id' => $row['responsable_id'] === null ? null : (int) $row['responsable_id'],
            'internal_notes' => $row['notas_internas'],
            'privacy_accepted_at' => Database::isoDate($row['privacidad_aceptada_en']),
            'created_at' => Database::isoDate($row['creada_en']),
            'updated_at' => Database::isoDate($row['actualizada_en']),
        ];
    }

    public function countRecentFromIp(string $ipHash): int
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM solicitudes_secretaria
             WHERE ip_hash = :ip AND creada_en > UTC_TIMESTAMP() - INTERVAL 1 HOUR',
            ['ip' => $ipHash]
        );
    }

    /**
     * @param array<string, mixed> $data
     * @return array{id: int, status: string, created_at: string}
     */
    public function create(array $data, string $ipHash): array
    {
        $now = Database::now();
        $id = $this->db->insert(
            'INSERT INTO solicitudes_secretaria
                (tipo, nombre_solicitante, email, telefono, mensaje, estado, privacidad_aceptada_en, ip_hash, creada_en, actualizada_en)
             VALUES (:tipo, :nombre, :email, :telefono, :mensaje, \'pendiente\', :privacidad, :ip, :creada, :actualizada)',
            [
                'tipo' => $data['type'],
                'nombre' => $data['name'],
                'email' => $data['email'],
                'telefono' => $data['phone'] ?? null,
                'mensaje' => $data['message'],
                'privacidad' => $now,
                'ip' => $ipHash,
                'creada' => $now,
                'actualizada' => $now,
            ]
        );

        return ['id' => $id, 'status' => 'pendiente', 'created_at' => Database::isoDate($now)];
    }

    /** @return array{items: list<array<string, mixed>>, limit: int, offset: int, total: int} */
    public function list(int $limit, int $offset, ?string $status): array
    {
        $where = $status === null ? '' : 'WHERE estado = :estado';
        $params = $status === null ? [] : ['estado' => $status];

        $total = (int) $this->db->value("SELECT COUNT(*) FROM solicitudes_secretaria {$where}", $params);
        $rows = $this->db->all(
            "SELECT * FROM solicitudes_secretaria {$where} ORDER BY creada_en DESC, id DESC LIMIT :limit OFFSET :offset",
            $params + ['limit' => $limit, 'offset' => $offset]
        );

        return [
            'items' => array_map([self::class, 'serialize'], $rows),
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
        ];
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM solicitudes_secretaria WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Solicitud no encontrada.');
        }

        return self::serialize($row);
    }

    /** @param array<string, mixed> $data Campos validados: status, assignee_id, internal_notes. */
    public function update(int $id, array $data): void
    {
        $current = $this->find($id);
        if (isset($data['status']) && $data['status'] !== $current['status']
            && !in_array($data['status'], self::TRANSITIONS[$current['status']], true)) {
            throw HttpException::validation([
                'status' => sprintf(
                    'No se puede pasar de "%s" a "%s". Opciones: %s.',
                    $current['status'],
                    $data['status'],
                    implode(', ', self::TRANSITIONS[$current['status']])
                ),
            ]);
        }

        [$set, $params] = $this->setClause($data, [
            'status' => 'estado',
            'assignee_id' => 'responsable_id',
            'internal_notes' => 'notas_internas',
        ]);
        if ($set === '') {
            return;
        }

        $params['id'] = $id;
        $this->db->run("UPDATE solicitudes_secretaria SET {$set}, actualizada_en = UTC_TIMESTAMP() WHERE id = :id", $params);
    }

    /** Borrado definitivo (derecho de supresión del RGPD). */
    public function delete(int $id): void
    {
        $this->find($id);
        $this->db->run('DELETE FROM solicitudes_secretaria WHERE id = :id', ['id' => $id]);
    }
}
