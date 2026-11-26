# Web pública 2: backend (API REST en PHP)

Backend de la **web pública del IES Ramón Arcas Meca**, dentro del Proyecto Intermodular del CFGS de Desarrollo de Aplicaciones Web (curso 2026/2027).

Sigue el stack que fija la memoria técnica (apartado 6.4): **PHP sin framework** y **base de datos relacional MySQL/MariaDB**. Implementa los contratos de [docs/especificacion-endpoints.md](../../../docs/especificacion-endpoints.md) y el esquema de [docs/esquema-inicial-datos.md](../../../docs/esquema-inicial-datos.md). Incluye:

- **API pública** de solo lectura: menú, noticias, documentos descargables, programas, departamentos, personas, enseñanzas, configuración del centro y `sitemap.xml`.
- **Formulario de Secretaría** (cita previa y trámites), con validación, aceptación de privacidad, campo trampa contra bots y límite de solicitudes por IP.
- **Backoffice** (`/api/admin/v1`): login con token, roles y permisos, auditoría y CRUD de noticias, programas, documentos (con subida de ficheros), departamentos, personas, configuración, usuarios y solicitudes de Secretaría.
- **Migraciones** automáticas y creación del primer administrador.

No comparte base de datos, sesión ni autenticación con la intranet.

## Tecnologías

| Capa | Tecnología |
|---|---|
| Lenguaje | PHP 8.1 o superior, sin framework ni Composer |
| Servidor web | Apache 2.4 (en Docker) o el servidor integrado de PHP (desarrollo) |
| Base de datos | MySQL 8.4 (Docker) o MariaDB 10.6 o superior, mediante PDO |
| Seguridad | Tokens opacos de 256 bits (se guarda solo su SHA-256) y Argon2id para las contraseñas |
| Configuración | Fichero `.env` |
| Pruebas | Ejecutor propio sin dependencias, más un smoke test contra MySQL real |

## Estructura

```
backend/
├── public/                # Única carpeta expuesta por el servidor web
│   ├── index.php          # Controlador frontal: todas las peticiones entran aquí
│   └── .htaccess          # Reescritura de rutas si se usa Apache con AllowOverride
├── src/
│   ├── bootstrap.php      # Autoloader PSR-4 propio y carga del .env
│   ├── routes.php         # Tabla de rutas y permiso de cada una
│   ├── Core/              # Application, Router, Request, Response, Database, Config, Validator
│   ├── Security/          # AuthService (login y sesiones), Permissions (roles), Passwords
│   ├── Repositories/      # Consultas SQL (siempre con sentencias preparadas)
│   ├── Services/          # DocumentStorage (subida y descarga de ficheros)
│   └── Controllers/       # PublicApi/ (web) y Admin/ (backoffice)
├── database/migrations/   # 001_esquema_inicial.sql y 002_datos_iniciales.sql
├── bin/setup.php          # Aplica migraciones y crea el administrador inicial
├── storage/documents/     # Ficheros subidos (fuera de public/, no se versionan)
├── tests/                 # Pruebas unitarias (run.php) y smoke test (smoke_mysql.php)
├── docker/                # Configuración de Apache y PHP, y script de arranque del contenedor
├── Dockerfile
├── docker-compose.yml     # API + MySQL
└── .env.example           # Plantilla de configuración (copiar a .env)
```

---

## Puesta en marcha

Hay dos formas de montarlo:

- **Opción A (recomendada): todo en Docker.** Solo necesitas Docker. La API y MySQL corren en contenedores.
- **Opción B: PHP en tu equipo.** PHP corre en tu sistema y MySQL va en Docker o instalado (MySQL o MariaDB).

Los programas necesarios y cómo instalarlos en Windows y Linux están en [README2.md](../../../README2.md#web-publica2-backend-php).

Todos los comandos se ejecutan **desde la carpeta `apps/web-publica2/backend`**.

### 1. Crear el fichero `.env`

**Windows (PowerShell):**

```powershell
Copy-Item .env.example .env
```

**Linux:**

```bash
cp .env.example .env
```

Después edita `.env` y rellena como mínimo `APP_SECRET`, `DB_PASSWORD` y `DB_ROOT_PASSWORD`. Para generar valores aleatorios (sirve en Windows y en Linux, con PHP instalado):

```bash
php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
```

Sin PHP: en Linux usa `openssl rand -hex 32`; en PowerShell, `-join ((1..64) | ForEach-Object { '{0:x}' -f (Get-Random -Maximum 16) })`.

Para poder entrar al backoffice, rellena también las tres variables `INITIAL_ADMIN_*`: el administrador inicial se crea si todavía no hay usuarios.

> `.env` contiene secretos y **no se sube al repositorio** (está en `.gitignore`). Solo se versiona `.env.example`.

### 2A. Arrancar con Docker (opción A)

**Windows (PowerShell) y Linux:**

```bash
docker compose up -d --build
docker compose ps
```

Al arrancar, el contenedor `api` espera a MySQL, **aplica las migraciones pendientes**, crea el administrador inicial si procede y levanta Apache. Lo que hace queda en el log:

```bash
docker compose logs api
```

- API: <http://127.0.0.1:8090>
- MySQL: `127.0.0.1:3307` (solo desde tu equipo), por si quieres conectar con un cliente gráfico.

Comandos útiles:

```bash
docker compose stop                       # parar, conservando los datos
docker compose up -d                      # volver a arrancar
docker compose up -d --build              # reconstruir tras cambiar el código
docker compose exec api php bin/setup.php # aplicar migraciones nuevas sin reiniciar
docker compose down -v                    # BORRAR contenedores, base de datos y documentos subidos
```

> El contenedor lee el `.env` al crearse. Si lo cambias (por ejemplo, para añadir `INITIAL_ADMIN_*` después), ejecuta `docker compose up -d`: Compose recrea la API con los valores nuevos y el arranque vuelve a ejecutar `setup.php`.

### 2B. Arrancar con PHP en tu equipo (opción B)

Necesitas PHP 8.1 o superior con las extensiones `pdo_mysql`, `mbstring`, `fileinfo` y `openssl` (compruébalo con `php -m`).

1. **Base de datos.** Elige una:
   - MySQL en Docker (solo la base de datos): `docker compose up -d database`. Deja `DB_HOST=127.0.0.1` y `DB_PORT=3307` en el `.env`.
   - MySQL o MariaDB instalado en el sistema: crea la base y el usuario (ver abajo) y pon `DB_PORT=3306` en el `.env`.

2. **Preparar la base de datos** (migraciones y administrador inicial):

   ```bash
   php bin/setup.php
   ```

3. **Arrancar el servidor de desarrollo:**

   ```bash
   php -S 127.0.0.1:8090 -t public -d upload_max_filesize=12M -d post_max_size=14M public/index.php
   ```

   Se detiene con `Ctrl+C`. El servidor integrado de PHP es solo para desarrollo; en producción se usa Apache (como en Docker).

**Crear la base de datos en un MySQL/MariaDB instalado.** Abre la consola como administrador (`sudo mysql` en Linux, o `mysql -u root -p` en Windows) y ejecuta esto, con la misma contraseña que pusiste en `DB_PASSWORD`:

```sql
CREATE DATABASE web_publica2 CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'web_publica2'@'localhost' IDENTIFIED BY 'la-contraseña-de-DB_PASSWORD';
GRANT ALL PRIVILEGES ON web_publica2.* TO 'web_publica2'@'localhost';
FLUSH PRIVILEGES;
```

Con `DB_HOST=127.0.0.1`, algunos MySQL identifican la conexión como `'web_publica2'@'127.0.0.1'` y no como `@'localhost'`. Si el login falla, crea también ese usuario o usa `DB_HOST=localhost`.

### 3. Comprobar que funciona

**Windows (PowerShell):**

```powershell
Invoke-RestMethod http://127.0.0.1:8090/api/public/v1/health
Invoke-RestMethod http://127.0.0.1:8090/api/public/v1/health/database
Invoke-RestMethod http://127.0.0.1:8090/api/public/v1/pages

$login = Invoke-RestMethod -Method Post -ContentType 'application/json' `
  -Uri http://127.0.0.1:8090/api/admin/v1/auth/login `
  -Body '{"email":"admin@tu-centro.es","password":"la-contraseña-del-.env"}'
Invoke-RestMethod http://127.0.0.1:8090/api/admin/v1/auth/me -Headers @{ Authorization = "Bearer $($login.access_token)" }
```

**Linux:**

```bash
curl http://127.0.0.1:8090/api/public/v1/health
curl http://127.0.0.1:8090/api/public/v1/health/database
curl http://127.0.0.1:8090/api/public/v1/pages

TOKEN=$(curl -s -X POST http://127.0.0.1:8090/api/admin/v1/auth/login \
  -H 'Content-Type: application/json' \
  -d '{"email":"admin@tu-centro.es","password":"la-contraseña-del-.env"}' \
  | sed -E 's/.*"access_token":"([^"]+)".*/\1/')
curl http://127.0.0.1:8090/api/admin/v1/auth/me -H "Authorization: Bearer $TOKEN"
```

Ejemplo de subida de un documento (Linux; en Windows 10 y 11 también existe `curl.exe`):

```bash
curl -X POST http://127.0.0.1:8090/api/admin/v1/documents \
  -H "Authorization: Bearer $TOKEN" \
  -F name="Calendario escolar" -F category=institucional -F published=true \
  -F file=@calendario.pdf
```

### 4. Conectar el frontend Astro

Las rutas `/pages`, `/news`, `/news/{id}` y `/programs` devuelven la misma forma que espera [apps/web-publica/frontend/src/lib/public-api.ts](../../web-publica/frontend/src/lib/public-api.ts). Para usar este backend, arranca el frontend apuntando a él:

```powershell
$env:API_BASE_URL = "http://127.0.0.1:8090/api/public/v1"   # Windows
```

```bash
export API_BASE_URL=http://127.0.0.1:8090/api/public/v1       # Linux
```

Pon en `PUBLIC_SITE_URL` la URL pública del frontend, para que `sitemap.xml` genere enlaces correctos. Si un panel de backoffice en el navegador llama a la API, añade su origen a `CORS_ALLOWED_ORIGINS`.

---

## Configuración (`.env`)

| Variable | Descripción |
|---|---|
| `APP_SECRET` | **Obligatoria**, 32 caracteres o más. Clave de las huellas HMAC de IP y correos (límites de intentos). |
| `DB_HOST`, `DB_PORT` | Servidor MySQL. Con Docker completo, la API usa `database:3306` sin tocar nada. |
| `DB_NAME`, `DB_USER`, `DB_PASSWORD` | Base de datos y usuario de la aplicación. |
| `DB_ROOT_PASSWORD` | Contraseña de root del contenedor MySQL. Solo se usa al crear el volumen por primera vez. |
| `PUBLIC_SITE_URL` | URL del frontend público, para `sitemap.xml`. |
| `CORS_ALLOWED_ORIGINS` | Orígenes permitidos (separados por comas) para llamar a la API desde un navegador. |
| `ADMIN_SESSION_TTL_MINUTES` | Duración de la sesión del backoffice. Por defecto, 120. |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCK_MINUTES` | Bloqueo tras intentos fallidos de login con un mismo correo. Por defecto, 5 intentos y 15 minutos. |
| `SECRETARIAT_MAX_REQUESTS_PER_HOUR` | Solicitudes de Secretaría por IP y hora. Por defecto, 5. |
| `STORAGE_PATH`, `UPLOAD_MAX_BYTES` | Carpeta de documentos subidos y tamaño máximo. Por defecto, `storage/documents` y 10 MB. |
| `INITIAL_ADMIN_EMAIL`, `INITIAL_ADMIN_NAME`, `INITIAL_ADMIN_PASSWORD` | Primer administrador: rellena **las tres o ninguna**. La contraseña debe tener 12 caracteres o más. Solo se crea si no hay usuarios. |

## Base de datos

`bin/setup.php` aplica en orden los ficheros de `database/migrations/` que faltan y los registra en `schema_migrations`. Puede ejecutarse tantas veces como quieras. Para cambiar el esquema, añade un fichero nuevo (`003_...sql`); **no edites uno ya aplicado**.

Sobre el esquema aprobado se han cerrado las decisiones que la especificación dejaba pendientes:

| Tabla | Decisión |
|---|---|
| `documentos` | Campo `publicado`: un documento solo se lista y descarga si está publicado. Categorías: `institucional`, `familias` y `programa`. |
| `personas` | Campo `publicable` (por defecto `FALSE`): por el RGPD, nadie aparece en la web sin autorización expresa. Tipos: `equipo_directivo`, `claustro` y `consejo_escolar`. |
| `departamentos` | Campo `publicado`. |
| `configuracion_centro` | Campo `publica`: las claves internas no salen en `/center-config`. |
| `noticias` | Estados `borrador` y `publicada`. Solo se ven las publicadas con fecha pasada; con fecha futura, la publicación queda programada. |
| `solicitudes_secretaria` | Tipos `cita_previa`, `matricula`, `certificado` y `otro_tramite`. Estados `pendiente`, `en_curso` y `finalizada`, el mismo patrón de ticket que la intranet. Guarda responsable, notas internas y la fecha de aceptación de la privacidad. |
| `usuarios_backoffice`, `sesiones_backoffice`, `intentos_login`, `auditoria_backoffice` | Tablas nuevas del backoffice. |

Las claves foráneas impiden borrar en cascada contenido editorial: un documento adjunto a un programa no se puede borrar (409) hasta quitarlo del programa.

## Endpoints

Los errores usan siempre el mismo formato: `{"detail": "mensaje"}`, y en los 422 se añade `{"errors": {"campo": "motivo"}}`.

### API pública: `/api/public/v1` (sin autenticación)

| Método | Ruta | Descripción |
|---|---|---|
| GET | `/health` | Estado de la API. |
| GET | `/health/database` | Conexión con MySQL (`SELECT 1`). Si falla, devuelve 503. |
| GET | `/pages` | Árbol del menú (páginas visibles). |
| GET | `/news?limit=&offset=` | Noticias publicadas, de la más reciente a la más antigua. |
| GET | `/news/{id}` | Noticia publicada con su cuerpo. |
| GET | `/documents?category=&page_id=&program_id=` | Documentos publicados. |
| GET | `/documents/{id}/download` | Descarga del fichero. |
| GET | `/programs?category=` | Programas activos. |
| GET | `/programs/{id}` | Programa con sus documentos y departamentos. |
| GET | `/departments` | Departamentos publicados con sus programas activos. |
| GET | `/people?type=` | Personas autorizadas. |
| GET | `/education` | Enseñanzas y materias optativas. |
| GET | `/center-config` | Datos públicos del centro. |
| POST | `/secretariat/requests` | Nueva solicitud de cita previa o trámite. Devuelve 201, 422 o 429. |
| GET | `/sitemap.xml` (también en `/sitemap.xml`) | Mapa del sitio para buscadores. |

Ejemplo de cuerpo de `POST /secretariat/requests`:

```json
{
  "type": "cita_previa",
  "name": "Nombre y apellidos",
  "email": "persona@example.es",
  "phone": "968 000 000",
  "message": "Motivo de la solicitud",
  "privacy_accepted": true
}
```

### Backoffice: `/api/admin/v1` (cabecera `Authorization: Bearer <token>`)

| Método | Ruta | Permiso |
|---|---|---|
| POST | `/auth/login` | Público. Devuelve `access_token`, `expires_in` y `user`. Tras 5 fallos responde 429. |
| POST | `/auth/logout` · GET `/auth/me` · GET `/roles` | Sesión iniciada. |
| GET, POST | `/users` · PATCH `/users/{id}` | `usuarios.gestionar` |
| GET, POST | `/news`, `/programs`, `/departments`, `/people`, `/documents` | `contenido.gestionar` |
| GET, PUT, DELETE | `/news/{id}`, `/programs/{id}`, `/departments/{id}`, `/people/{id}`, `/documents/{id}` | `contenido.gestionar` |
| GET | `/documents/{id}/download` | `contenido.gestionar` (también para documentos sin publicar). |
| GET, PUT | `/center-config` · DELETE `/center-config/{clave}` | `contenido.gestionar` |
| GET | `/secretariat/requests?status=` · GET, PATCH, DELETE `/secretariat/requests/{id}` | `solicitudes.gestionar` |
| GET | `/audit-logs?action=` | `auditoria.ver` |

Notas:

- `POST /documents` es `multipart/form-data` con los campos `name`, `category`, `published` (`true`/`false`) y `file`. Se aceptan PDF, DOCX, XLSX, ODT, ODS, PNG y JPG. El tipo se detecta por el contenido, no por la extensión.
- `PUT` admite actualizaciones parciales: solo cambia los campos que envíes. En programas se envían `document_ids` y `department_ids`; en departamentos, `program_ids`; en documentos, `page_ids`.
- `PUT /center-config` recibe `{"entries": [{"key": "telefono", "value": "968 000 000", "public": true}]}`.
- `PATCH /secretariat/requests/{id}` recibe `status`, `assignee_id` e `internal_notes`. Transiciones permitidas: `pendiente → en_curso | finalizada`, `en_curso → pendiente | finalizada` y `finalizada → en_curso`.

### Roles

| Rol | Permisos |
|---|---|
| `admin` | Todos (`*`), incluidos los usuarios y la auditoría. |
| `editor` | `contenido.gestionar`: noticias, programas, documentos, departamentos, personas y configuración. |
| `secretaria` | `solicitudes.gestionar`: cola de solicitudes de Secretaría. |

Al desactivar un usuario o cambiar su contraseña se revocan todas sus sesiones. No se puede desactivar ni degradar al último administrador activo.

## Pruebas

**Pruebas unitarias.** No necesitan base de datos ni Composer:

```bash
php tests/run.php                        # con PHP en tu equipo
docker compose exec api php tests/run.php  # dentro del contenedor
```

**Smoke test contra MySQL real.** Necesita la API en marcha. Recorre por HTTP el flujo completo (login y permisos, CRUD, subida y descarga de documentos, publicación de noticias, contenido público, sitemap, Secretaría, auditoría y logout) y **borra todo lo que crea** al terminar. Por seguridad, solo funciona con una base de datos local.

```bash
docker compose exec api php tests/smoke_mysql.php   # opción A
php tests/smoke_mysql.php                           # opción B (API en http://127.0.0.1:8090)
```

Si la API está en otra dirección, indícala con la variable `SMOKE_BASE_URL`.

## Solución de problemas

| Síntoma | Causa probable | Solución |
|---|---|---|
| `docker compose up` termina con `failed to execute bake` | Pasa al lanzar Compose desde Git Bash en Windows | Ejecútalo desde PowerShell. |
| El contenedor `api` se reinicia una y otra vez | `setup.php` ha fallado: falta `APP_SECRET`, `INITIAL_ADMIN_*` está a medias, etc. | Mira `docker compose logs api`, corrige el `.env` y ejecuta `docker compose up -d`. |
| `/health/database` devuelve 503 | MySQL apagado, credenciales incorrectas o PHP sin `pdo_mysql` | Comprueba `docker compose ps`, el `.env` y `php -m`. El motivo exacto aparece en el log del servidor. |
| `could not find driver` en `php bin/setup.php` | PHP sin la extensión `pdo_mysql` | Actívala como se explica en [README2.md](../../../README2.md#web-publica2-backend-php). |
| `Access denied for user` | La contraseña del `.env` no coincide con la del volumen de MySQL | MySQL solo lee `DB_PASSWORD` al crear el volumen. Restaura la contraseña original o, si no tienes datos que conservar, ejecuta `docker compose down -v`. |
| El login devuelve 401 con el administrador inicial | No se creó porque ya había usuarios, o falta `INITIAL_ADMIN_*` | Revisa la salida de `php bin/setup.php` (o `docker compose logs api`). |
| El login devuelve 429 | Demasiados intentos fallidos con ese correo | Espera `LOGIN_LOCK_MINUTES` (15 minutos por defecto). |
| La subida devuelve 413 | El fichero supera `UPLOAD_MAX_BYTES` o el límite de PHP | En la opción B arranca `php -S` con los `-d` del paso 2B. |
| Puerto 8090 o 3307 ocupado | Otro servicio usa ese puerto | Cambia el puerto de la izquierda en `docker-compose.yml` (por ejemplo, `"127.0.0.1:8091:80"`). |

## Licencia

Distribuido bajo licencia **MIT**. Ver [LICENSE](LICENSE).
