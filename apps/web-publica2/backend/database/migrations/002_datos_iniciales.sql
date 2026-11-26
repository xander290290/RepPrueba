-- Datos iniciales: menú del sitio, enseñanzas y configuración pública básica.
-- Se usan INSERT ... ON DUPLICATE KEY UPDATE para que el fichero sea seguro
-- aunque se ejecute sobre datos existentes.

SET NAMES utf8mb4;

INSERT INTO paginas (slug, titulo, orden, tipo_contenido, visible)
VALUES
    ('inicio', 'Inicio', 0, 'inicio', TRUE),
    ('organizacion', 'Organización', 1, 'pagina', TRUE),
    ('familias', 'Familias', 2, 'pagina', TRUE),
    ('ensenanzas', 'Enseñanzas', 3, 'pagina', TRUE),
    ('secretaria', 'Secretaría', 4, 'pagina', TRUE),
    ('programas', 'Programas', 5, 'programas', TRUE),
    ('noticias', 'Noticias', 6, 'noticias', TRUE),
    ('contacto', 'Contacto', 7, 'pagina', TRUE),
    ('aula-creativa', 'Aula creativa', 8, 'pagina', TRUE)
ON DUPLICATE KEY UPDATE
    titulo = VALUES(titulo),
    orden = VALUES(orden),
    tipo_contenido = VALUES(tipo_contenido),
    visible = VALUES(visible);

INSERT INTO ensenanzas (nombre, orden)
VALUES
    ('ESO', 1),
    ('Bachillerato', 2),
    ('Formación Profesional', 3)
ON DUPLICATE KEY UPDATE orden = VALUES(orden);

INSERT INTO configuracion_centro (clave, valor, publica)
VALUES
    ('nombre', 'IES Ramón Arcas Meca', TRUE),
    ('localizacion', 'Totana, Murcia', TRUE),
    ('redes_sociales', '[]', TRUE)
ON DUPLICATE KEY UPDATE clave = clave;
