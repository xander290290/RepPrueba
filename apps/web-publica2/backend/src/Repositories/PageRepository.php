<?php
declare(strict_types=1);

namespace App\Repositories;

/** Árbol de navegación (tabla paginas con autorreferencia padre_id). */
final class PageRepository extends Repository
{
    /** @return list<array<string, mixed>> Páginas visibles ordenadas, sin anidar. */
    public function visible(): array
    {
        return $this->db->all(
            'SELECT page.id, page.slug, page.titulo, page.orden, page.padre_id, parent.slug AS parent_slug
             FROM paginas AS page
             LEFT JOIN paginas AS parent ON parent.id = page.padre_id
             WHERE page.visible = TRUE
             ORDER BY page.orden, page.titulo'
        );
    }

    /**
     * Devuelve el menú como árbol. Una página hija solo aparece si su padre
     * también es visible.
     *
     * @return list<array<string, mixed>>
     */
    public function tree(): array
    {
        return self::buildTree($this->visible());
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    public static function buildTree(array $rows): array
    {
        $children = [];
        foreach ($rows as $row) {
            $children[$row['padre_id'] === null ? 0 : (int) $row['padre_id']][] = $row;
        }

        $build = static function (int $parentId) use (&$build, $children): array {
            $nodes = [];
            foreach ($children[$parentId] ?? [] as $row) {
                $nodes[] = [
                    'id' => (int) $row['id'],
                    'slug' => $row['slug'],
                    'title' => $row['titulo'],
                    'parent_slug' => $row['parent_slug'],
                    'order' => (int) $row['orden'],
                    'children' => $build((int) $row['id']),
                ];
            }

            return $nodes;
        };

        return $build(0);
    }

    /** @param list<int> $ids */
    public function assertExist(array $ids): void
    {
        $this->assertIdsExist('paginas', $ids, 'page_ids');
    }
}
