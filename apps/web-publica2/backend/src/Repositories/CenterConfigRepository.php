<?php
declare(strict_types=1);

namespace App\Repositories;

/**
 * Configuración clave-valor del centro. Solo las claves marcadas como públicas
 * llegan a la web; el resto (por ejemplo, correos internos) se queda en el
 * backoffice.
 */
final class CenterConfigRepository extends Repository
{
    /** Claves conocidas y su nombre en la respuesta pública. */
    public const PUBLIC_FIELDS = [
        'nombre' => 'name',
        'localizacion' => 'location',
        'direccion' => 'address',
        'telefono' => 'phone',
        'email' => 'email',
        'redes_sociales' => 'social_links',
    ];

    /** @return array<string, mixed> Forma fija de /center-config. */
    public function publicConfig(): array
    {
        $values = array_column(
            $this->db->all('SELECT clave, valor FROM configuracion_centro WHERE publica = TRUE'),
            'valor',
            'clave'
        );

        $config = [];
        foreach (self::PUBLIC_FIELDS as $key => $field) {
            $config[$field] = $values[$key] ?? null;
        }

        $social = json_decode((string) ($values['redes_sociales'] ?? '[]'), true);
        $config['social_links'] = is_array($social) ? array_values($social) : [];

        return $config;
    }

    /** @return list<array{key: string, value: string, public: bool}> */
    public function all(): array
    {
        return array_map(static fn (array $row) => [
            'key' => $row['clave'],
            'value' => $row['valor'],
            'public' => (bool) $row['publica'],
        ], $this->db->all('SELECT clave, valor, publica FROM configuracion_centro ORDER BY clave'));
    }

    /** @param list<array{key: string, value: string, public: bool}> $entries */
    public function upsert(array $entries): void
    {
        $this->db->transaction(function () use ($entries): void {
            foreach ($entries as $entry) {
                $this->db->run(
                    'INSERT INTO configuracion_centro (clave, valor, publica) VALUES (:clave, :valor, :publica)
                     ON DUPLICATE KEY UPDATE valor = VALUES(valor), publica = VALUES(publica)',
                    ['clave' => $entry['key'], 'valor' => $entry['value'], 'publica' => $entry['public']]
                );
            }
        });
    }

    public function delete(string $key): bool
    {
        return $this->db->run('DELETE FROM configuracion_centro WHERE clave = :clave', ['clave' => $key])->rowCount() > 0;
    }
}
