-- Esquema relacional de la web pública (MySQL 8 / MariaDB 10.6 o superior).
--
-- Parte del esquema aprobado en docs/esquema-inicial-datos.md y añade:
--   * indicadores de publicación en documentos, departamentos, personas y
--     configuración del centro (la API pública solo muestra lo publicado);
--   * estados cerrados para noticias y solicitudes de Secretaría
--     (pendiente, en_curso y finalizada, el mismo patrón que la intranet);
--   * las tablas del backoffice: usuarios, sesiones, intentos de acceso y
--     auditoría.
--
-- bin/setup.php aplica este fichero una sola vez y lo registra en
-- schema_migrations.

SET NAMES utf8mb4;

-- Navegación y contenido ---------------------------------------------------

CREATE TABLE paginas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    padre_id BIGINT UNSIGNED NULL,
    slug VARCHAR(160) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    tipo_contenido VARCHAR(40) NOT NULL,
    visible BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id),
    UNIQUE KEY uq_paginas_slug (slug),
    KEY idx_paginas_padre_id (padre_id),
    CONSTRAINT fk_paginas_padre
        FOREIGN KEY (padre_id) REFERENCES paginas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE contenidos_paginas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    pagina_id BIGINT UNSIGNED NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    resumen TEXT NULL,
    cuerpo MEDIUMTEXT NOT NULL,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_contenidos_paginas_pagina_id (pagina_id),
    CONSTRAINT fk_contenidos_paginas_pagina
        FOREIGN KEY (pagina_id) REFERENCES paginas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Documentos, programas y departamentos ------------------------------------

CREATE TABLE documentos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(200) NOT NULL,
    categoria VARCHAR(40) NOT NULL,
    ruta_archivo VARCHAR(500) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    tamano_bytes BIGINT UNSIGNED NOT NULL,
    publicado BOOLEAN NOT NULL DEFAULT FALSE,
    subido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_documentos_ruta_archivo (ruta_archivo),
    KEY idx_documentos_categoria (categoria),
    CONSTRAINT chk_documentos_categoria
        CHECK (categoria IN ('institucional', 'familias', 'programa'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE pagina_documentos (
    pagina_id BIGINT UNSIGNED NOT NULL,
    documento_id BIGINT UNSIGNED NOT NULL,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (pagina_id, documento_id),
    KEY idx_pagina_documentos_documento_id (documento_id),
    CONSTRAINT fk_pagina_documentos_pagina
        FOREIGN KEY (pagina_id) REFERENCES paginas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_pagina_documentos_documento
        FOREIGN KEY (documento_id) REFERENCES documentos (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(200) NOT NULL,
    categoria VARCHAR(100) NOT NULL,
    descripcion TEXT NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id),
    KEY idx_programas_categoria (categoria)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programa_documentos (
    programa_id BIGINT UNSIGNED NOT NULL,
    documento_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (programa_id, documento_id),
    KEY idx_programa_documentos_documento_id (documento_id),
    CONSTRAINT fk_programa_documentos_programa
        FOREIGN KEY (programa_id) REFERENCES programas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_programa_documentos_documento
        FOREIGN KEY (documento_id) REFERENCES documentos (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departamentos (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    publicado BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id),
    UNIQUE KEY uq_departamentos_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE departamento_programa (
    departamento_id BIGINT UNSIGNED NOT NULL,
    programa_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (departamento_id, programa_id),
    KEY idx_departamento_programa_programa_id (programa_id),
    CONSTRAINT fk_departamento_programa_departamento
        FOREIGN KEY (departamento_id) REFERENCES departamentos (id)
        ON UPDATE CASCADE ON DELETE RESTRICT,
    CONSTRAINT fk_departamento_programa_programa
        FOREIGN KEY (programa_id) REFERENCES programas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Noticias, personas y oferta educativa ------------------------------------

CREATE TABLE noticias (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    titulo VARCHAR(200) NOT NULL,
    resumen TEXT NULL,
    cuerpo MEDIUMTEXT NOT NULL,
    publicada_en DATETIME NULL,
    estado VARCHAR(20) NOT NULL DEFAULT 'borrador',
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_noticias_estado (estado),
    KEY idx_noticias_publicada_en (publicada_en),
    CONSTRAINT chk_noticias_estado CHECK (estado IN ('borrador', 'publicada'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE personas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(100) NOT NULL,
    apellidos VARCHAR(150) NOT NULL,
    tipo VARCHAR(40) NOT NULL,
    cargo VARCHAR(160) NULL,
    orden INT NOT NULL DEFAULT 0,
    -- RGPD: una persona solo aparece en la web si el centro lo autoriza.
    publicable BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (id),
    KEY idx_personas_tipo (tipo),
    CONSTRAINT chk_personas_tipo
        CHECK (tipo IN ('equipo_directivo', 'claustro', 'consejo_escolar'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE ensenanzas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    orden INT NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ensenanzas_nombre (nombre)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE materias_optativas (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ensenanza_id BIGINT UNSIGNED NOT NULL,
    nombre VARCHAR(160) NOT NULL,
    descripcion TEXT NULL,
    PRIMARY KEY (id),
    KEY idx_materias_optativas_ensenanza_id (ensenanza_id),
    CONSTRAINT fk_materias_optativas_ensenanza
        FOREIGN KEY (ensenanza_id) REFERENCES ensenanzas (id)
        ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Configuración del centro -------------------------------------------------

CREATE TABLE configuracion_centro (
    clave VARCHAR(100) NOT NULL,
    valor TEXT NOT NULL,
    -- Solo las claves marcadas como públicas se devuelven en /center-config.
    publica BOOLEAN NOT NULL DEFAULT FALSE,
    PRIMARY KEY (clave)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Backoffice ---------------------------------------------------------------

CREATE TABLE usuarios_backoffice (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    nombre VARCHAR(160) NOT NULL,
    email VARCHAR(254) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    rol VARCHAR(30) NOT NULL,
    activo BOOLEAN NOT NULL DEFAULT TRUE,
    ultimo_acceso_en DATETIME NULL,
    creado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizado_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_usuarios_backoffice_email (email),
    CONSTRAINT chk_usuarios_backoffice_rol
        CHECK (rol IN ('admin', 'editor', 'secretaria'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE sesiones_backoffice (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    usuario_id BIGINT UNSIGNED NOT NULL,
    -- SHA-256 del token: el token en claro nunca se guarda.
    token_hash CHAR(64) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    expira_en DATETIME NOT NULL,
    revocada_en DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_sesiones_backoffice_token_hash (token_hash),
    KEY idx_sesiones_backoffice_usuario_id (usuario_id),
    KEY idx_sesiones_backoffice_expira_en (expira_en),
    CONSTRAINT fk_sesiones_backoffice_usuario
        FOREIGN KEY (usuario_id) REFERENCES usuarios_backoffice (id)
        ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE intentos_login (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- HMAC del correo y de la IP: permite limitar intentos sin guardar datos en claro.
    email_hash CHAR(64) NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    ocurrido_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_intentos_login_email (email_hash, ocurrido_en)
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE auditoria_backoffice (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    accion VARCHAR(60) NOT NULL,
    resultado VARCHAR(20) NOT NULL,
    actor_id BIGINT UNSIGNED NULL,
    recurso VARCHAR(40) NULL,
    recurso_id VARCHAR(64) NULL,
    ocurrida_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_auditoria_backoffice_ocurrida_en (ocurrida_en),
    KEY idx_auditoria_backoffice_actor_id (actor_id),
    CONSTRAINT fk_auditoria_backoffice_actor
        FOREIGN KEY (actor_id) REFERENCES usuarios_backoffice (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_auditoria_backoffice_resultado
        CHECK (resultado IN ('success', 'failure'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Secretaría ---------------------------------------------------------------

CREATE TABLE solicitudes_secretaria (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    tipo VARCHAR(40) NOT NULL,
    nombre_solicitante VARCHAR(160) NOT NULL,
    email VARCHAR(254) NOT NULL,
    telefono VARCHAR(30) NULL,
    mensaje TEXT NOT NULL,
    estado VARCHAR(30) NOT NULL DEFAULT 'pendiente',
    responsable_id BIGINT UNSIGNED NULL,
    notas_internas TEXT NULL,
    privacidad_aceptada_en DATETIME NOT NULL,
    ip_hash CHAR(64) NOT NULL,
    creada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    actualizada_en DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
        ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_solicitudes_secretaria_estado (estado),
    KEY idx_solicitudes_secretaria_ip (ip_hash, creada_en),
    CONSTRAINT fk_solicitudes_secretaria_responsable
        FOREIGN KEY (responsable_id) REFERENCES usuarios_backoffice (id)
        ON UPDATE CASCADE ON DELETE SET NULL,
    CONSTRAINT chk_solicitudes_secretaria_tipo
        CHECK (tipo IN ('cita_previa', 'matricula', 'certificado', 'otro_tramite')),
    CONSTRAINT chk_solicitudes_secretaria_estado
        CHECK (estado IN ('pendiente', 'en_curso', 'finalizada'))
) ENGINE=InnoDB DEFAULT CHARACTER SET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
