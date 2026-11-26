<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\HttpException;

/**
 * Documentos descargables: una única entidad reutilizada por páginas y
 * programas (memoria, apartado 6.3).
 */
final class DocumentRepository extends Repository
{
    public const CATEGORIES = ['institucional', 'familias', 'programa'];

    /** @return array<string, mixed> */
    public static function serializePublic(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'name' => $row['nombre'],
            'category' => $row['categoria'],
            'mime_type' => $row['mime_type'],
            'size_bytes' => (int) $row['tamano_bytes'],
            'download_url' => '/api/public/v1/documents/' . (int) $row['id'] . '/download',
        ];
    }

    /** @return array<string, mixed> */
    private function serializeAdmin(array $row): array
    {
        $item = self::serializePublic($row);
        $item['published'] = (bool) $row['publicado'];
        $item['uploaded_at'] = Database::isoDate($row['subido_en']);
        $item['updated_at'] = Database::isoDate($row['actualizado_en']);
        $item['page_ids'] = array_map('intval', array_column(
            $this->db->all('SELECT pagina_id FROM pagina_documentos WHERE documento_id = :id ORDER BY orden', ['id' => (int) $row['id']]),
            'pagina_id'
        ));
        $item['program_ids'] = array_map('intval', array_column(
            $this->db->all('SELECT programa_id FROM programa_documentos WHERE documento_id = :id', ['id' => (int) $row['id']]),
            'programa_id'
        ));

        return $item;
    }

    // Lectura pública -------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function listPublished(?string $category, ?int $pageId, ?int $programId): array
    {
        $joins = '';
        $where = ['d.publicado = TRUE'];
        $params = [];
        $order = 'd.categoria, d.nombre, d.id';

        if ($category !== null) {
            $where[] = 'd.categoria = :categoria';
            $params['categoria'] = $category;
        }
        if ($pageId !== null) {
            $joins .= ' JOIN pagina_documentos AS pd ON pd.documento_id = d.id AND pd.pagina_id = :pagina';
            $params['pagina'] = $pageId;
            $order = 'pd.orden, d.nombre, d.id';
        }
        if ($programId !== null) {
            $joins .= ' JOIN programa_documentos AS pr ON pr.documento_id = d.id AND pr.programa_id = :programa';
            $params['programa'] = $programId;
        }

        $rows = $this->db->all(
            'SELECT d.* FROM documentos AS d' . $joins . ' WHERE ' . implode(' AND ', $where) . ' ORDER BY ' . $order,
            $params
        );

        return array_map([self::class, 'serializePublic'], $rows);
    }

    /** @return array<string, mixed> Fila completa (incluye ruta_archivo). */
    public function findPublishedRow(int $id): array
    {
        $row = $this->db->one('SELECT * FROM documentos WHERE id = :id AND publicado = TRUE', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Documento no encontrado.');
        }

        return $row;
    }

    // Backoffice ------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function listAll(?string $category): array
    {
        $where = $category === null ? '' : 'WHERE categoria = :categoria';
        $params = $category === null ? [] : ['categoria' => $category];
        $rows = $this->db->all("SELECT * FROM documentos {$where} ORDER BY subido_en DESC, id DESC", $params);

        return array_map(fn (array $row) => $this->serializeAdmin($row), $rows);
    }

    /** @return array<string, mixed> */
    public function findRow(int $id): array
    {
        $row = $this->db->one('SELECT * FROM documentos WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Documento no encontrado.');
        }

        return $row;
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        return $this->serializeAdmin($this->findRow($id));
    }

    /** @param array{name: string, category: string, published: bool, file: string, mime_type: string, size: int} $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO documentos (nombre, categoria, ruta_archivo, mime_type, tamano_bytes, publicado, subido_en, actualizado_en)
             VALUES (:nombre, :categoria, :ruta, :mime, :tamano, :publicado, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
            [
                'nombre' => $data['name'],
                'categoria' => $data['category'],
                'ruta' => $data['file'],
                'mime' => $data['mime_type'],
                'tamano' => $data['size'],
                'publicado' => $data['published'],
            ]
        );
    }

    /** @param array<string, mixed> $data Campos validados: name, category, published, page_ids. */
    public function update(int $id, array $data): void
    {
        $this->db->transaction(function () use ($id, $data): void {
            [$set, $params] = $this->setClause($data, [
                'name' => 'nombre',
                'category' => 'categoria',
                'published' => 'publicado',
            ]);
            if ($set !== '') {
                $params['id'] = $id;
                $this->db->run("UPDATE documentos SET {$set}, actualizado_en = UTC_TIMESTAMP() WHERE id = :id", $params);
            }

            if (array_key_exists('page_ids', $data)) {
                $this->db->run('DELETE FROM pagina_documentos WHERE documento_id = :id', ['id' => $id]);
                foreach ($data['page_ids'] as $order => $pageId) {
                    $this->db->run(
                        'INSERT INTO pagina_documentos (pagina_id, documento_id, orden) VALUES (:pagina, :documento, :orden)',
                        ['pagina' => $pageId, 'documento' => $id, 'orden' => $order]
                    );
                }
            }
        });
    }

    /**
     * Borra el registro si ningún programa lo usa todavía. Los vínculos con
     * páginas se eliminan con él. Devuelve el nombre del fichero que hay que
     * borrar del almacenamiento.
     */
    public function delete(int $id): string
    {
        $row = $this->findRow($id);
        $programs = (int) $this->db->value('SELECT COUNT(*) FROM programa_documentos WHERE documento_id = :id', ['id' => $id]);
        if ($programs > 0) {
            throw HttpException::conflict('El documento está adjunto a uno o más programas. Quítalo de esos programas antes de borrarlo.');
        }

        $this->db->transaction(function () use ($id): void {
            $this->db->run('DELETE FROM pagina_documentos WHERE documento_id = :id', ['id' => $id]);
            $this->db->run('DELETE FROM documentos WHERE id = :id', ['id' => $id]);
        });

        return (string) $row['ruta_archivo'];
    }

    /** @param list<int> $ids */
    public function assertExist(array $ids): void
    {
        $this->assertIdsExist('documentos', $ids, 'document_ids');
    }
}
