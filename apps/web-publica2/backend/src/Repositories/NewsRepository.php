<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Core\HttpException;

final class NewsRepository extends Repository
{
    public const STATUSES = ['borrador', 'publicada'];

    /** Condición de "publicada": estado publicada y fecha no futura. */
    private const PUBLISHED = "estado = 'publicada' AND publicada_en IS NOT NULL AND publicada_en <= UTC_TIMESTAMP()";

    /** @return array<string, mixed> */
    private static function serialize(array $row, bool $withBody, bool $admin = false): array
    {
        $item = [
            'id' => (int) $row['id'],
            'title' => $row['titulo'],
            'summary' => $row['resumen'],
            'published_at' => Database::isoDate($row['publicada_en']),
        ];
        if ($withBody) {
            $item['body'] = $row['cuerpo'];
        }
        if ($admin) {
            $item['status'] = $row['estado'];
            $item['created_at'] = Database::isoDate($row['creada_en']);
            $item['updated_at'] = Database::isoDate($row['actualizada_en']);
        }

        return $item;
    }

    // Lectura pública -------------------------------------------------------

    /** @return array{items: list<array<string, mixed>>, limit: int, offset: int, total: int} */
    public function listPublished(int $limit, int $offset): array
    {
        $total = (int) $this->db->value('SELECT COUNT(*) FROM noticias WHERE ' . self::PUBLISHED);
        $rows = $this->db->all(
            'SELECT id, titulo, resumen, publicada_en FROM noticias
             WHERE ' . self::PUBLISHED . '
             ORDER BY publicada_en DESC, id DESC
             LIMIT :limit OFFSET :offset',
            ['limit' => $limit, 'offset' => $offset]
        );

        return [
            'items' => array_map(static fn (array $row) => self::serialize($row, false), $rows),
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
        ];
    }

    /** @return array<string, mixed> */
    public function findPublished(int $id): array
    {
        $row = $this->db->one(
            'SELECT id, titulo, resumen, cuerpo, publicada_en FROM noticias WHERE id = :id AND ' . self::PUBLISHED,
            ['id' => $id]
        );
        if ($row === null) {
            throw HttpException::notFound('Noticia no encontrada.');
        }

        return self::serialize($row, true);
    }

    /** @return list<array{id: int, updated_at: string}> Para el sitemap. */
    public function publishedForSitemap(): array
    {
        $rows = $this->db->all(
            'SELECT id, actualizada_en FROM noticias WHERE ' . self::PUBLISHED . ' ORDER BY publicada_en DESC LIMIT 5000'
        );

        return array_map(static fn (array $row) => [
            'id' => (int) $row['id'],
            'updated_at' => substr((string) $row['actualizada_en'], 0, 10),
        ], $rows);
    }

    // Backoffice ------------------------------------------------------------

    /** @return array{items: list<array<string, mixed>>, limit: int, offset: int, total: int} */
    public function listAll(int $limit, int $offset, ?string $status): array
    {
        $where = $status === null ? '' : 'WHERE estado = :estado';
        $params = $status === null ? [] : ['estado' => $status];

        $total = (int) $this->db->value("SELECT COUNT(*) FROM noticias {$where}", $params);
        $rows = $this->db->all(
            "SELECT * FROM noticias {$where}
             ORDER BY COALESCE(publicada_en, creada_en) DESC, id DESC
             LIMIT :limit OFFSET :offset",
            $params + ['limit' => $limit, 'offset' => $offset]
        );

        return [
            'items' => array_map(static fn (array $row) => self::serialize($row, false, true), $rows),
            'limit' => $limit,
            'offset' => $offset,
            'total' => $total,
        ];
    }

    /** @return array<string, mixed> */
    public function find(int $id): array
    {
        $row = $this->db->one('SELECT * FROM noticias WHERE id = :id', ['id' => $id]);
        if ($row === null) {
            throw HttpException::notFound('Noticia no encontrada.');
        }

        return self::serialize($row, true, true);
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->db->insert(
            'INSERT INTO noticias (titulo, resumen, cuerpo, estado, publicada_en, creada_en, actualizada_en)
             VALUES (:titulo, :resumen, :cuerpo, :estado, :publicada_en, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
            [
                'titulo' => $data['title'],
                'resumen' => $data['summary'] ?? null,
                'cuerpo' => $data['body'],
                'estado' => $data['status'],
                'publicada_en' => $data['published_at'] ?? null,
            ]
        );
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data): void
    {
        [$set, $params] = $this->setClause($data, [
            'title' => 'titulo',
            'summary' => 'resumen',
            'body' => 'cuerpo',
            'status' => 'estado',
            'published_at' => 'publicada_en',
        ]);
        if ($set === '') {
            return;
        }

        $params['id'] = $id;
        $this->db->run("UPDATE noticias SET {$set}, actualizada_en = UTC_TIMESTAMP() WHERE id = :id", $params);
    }

    public function delete(int $id): void
    {
        $this->find($id);
        $this->db->run('DELETE FROM noticias WHERE id = :id', ['id' => $id]);
    }
}
