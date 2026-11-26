# Programas necesarios para montar `intranet2` y `web-publica2`

Esta guía explica qué programas hay que instalar para montar los dos backends y cómo instalarlos en **Windows** y en **Linux** (Ubuntu o Debian):

- [intranet2 (backend FastAPI + MongoDB)](#programas-necesarios-para-montar-intranet2-y-web-publica2): el resto de esta primera parte.
- [web-publica2 (backend PHP + MySQL)](#web-publica2-backend-php): la segunda parte, al final del documento.

Esta primera parte explica qué programas hay que instalar para montar el backend de la intranet ([apps/intranet2](apps/intranet2)).

Cuando estén instalados, sigue los pasos de montaje de [apps/intranet2/README.md](apps/intranet2/backend/README.md): entorno virtual, dependencias, `.env` y arranque.

---

## Resumen

| Programa | ¿Obligatorio? | Para qué sirve |
|---|---|---|
| **Git** | Sí | Clonar el repositorio y llevar el control de versiones. |
| **Python 3.10 o superior** (con `pip` y `venv`) | Sí | Ejecutar la API FastAPI e instalar sus dependencias. |
| **MongoDB** | Sí, con una de estas dos opciones: | Base de datos de la intranet. |
| ↳ Opción A: **Docker** (Docker Desktop o Docker Engine con Compose) | Recomendada | Levanta MongoDB en un contenedor con `docker compose up -d`. |
| ↳ Opción B: **MongoDB Community Server** | Alternativa | MongoDB instalado directamente en el sistema. |
| **mongosh** | Opcional | Consola para consultar MongoDB desde el terminal. |
| **MongoDB Compass** | Opcional | Interfaz gráfica para ver las colecciones. |
| **Visual Studio Code** | Opcional | Editor de código. |

> No necesitas Node.js ni Redis para este backend. Los paquetes de Python (FastAPI, pymongo, etc.) no se instalan a mano: se instalan con `pip install -r requirements.txt`, como indica el README de `intranet2`.

---

## Windows (10 u 11)

Todos los comandos usan **winget**, que viene de serie en Windows 10 (21H2 o posterior) y en Windows 11. Ábrelos en **PowerShell**. Para Docker y WSL, ábrelo **como administrador**.

Después de cada instalación, **cierra y vuelve a abrir PowerShell** para que se actualice el `PATH`.

### 1. Git

```powershell
winget install --id Git.Git -e
```

### 2. Python

```powershell
winget install --id Python.Python.3.12 -e
```

Si lo instalas a mano desde <https://www.python.org/downloads/>, marca la casilla **"Add python.exe to PATH"**. `pip` y `venv` ya vienen incluidos.

Para que PowerShell permita activar entornos virtuales (`.venv\Scripts\Activate.ps1`), ejecuta esto una sola vez:

```powershell
Set-ExecutionPolicy -Scope CurrentUser -ExecutionPolicy RemoteSigned
```

### 3a. MongoDB con Docker Desktop (recomendada)

Docker Desktop necesita **WSL 2**. En PowerShell **como administrador**:

```powershell
wsl --install
```

**Reinicia el equipo** y después instala Docker Desktop:

```powershell
winget install --id Docker.DockerDesktop -e
```

Abre **Docker Desktop** y espera a que indique *Engine running*. MongoDB no se instala aparte: lo descarga `docker compose up -d` desde la carpeta `intranet2`.

### 3b. MongoDB instalado en el sistema (alternativa)

```powershell
winget install --id MongoDB.Server -e
```

Se instala como servicio de Windows y escucha en el puerto **27017**. Para comprobar y arrancar el servicio:

```powershell
Get-Service MongoDB
Start-Service MongoDB
```

> En el `.env` de `intranet2` pon `MONGO_URI=mongodb://localhost:27017`. La plantilla trae el puerto 27018, que es el de Docker.

### 4. Opcionales

```powershell
winget install --id MongoDB.Shell -e                 # mongosh
winget install --id MongoDB.Compass.Community -e     # MongoDB Compass
winget install --id Microsoft.VisualStudioCode -e    # VS Code
```

---

## Linux (Ubuntu 22.04 / 24.04 y Debian)

Los comandos usan `apt` y `sudo`. Para otras distribuciones, cambia `apt` por el gestor correspondiente (`dnf` en Fedora, `pacman` en Arch).

Primero actualiza el índice de paquetes:

```bash
sudo apt update
```

### 1. Git

```bash
sudo apt install -y git
```

### 2. Python, pip y venv

Ubuntu 22.04 trae Python 3.10 y Ubuntu 24.04 trae Python 3.12. Las dos versiones sirven.

```bash
sudo apt install -y python3 python3-pip python3-venv
```

En Linux se usa `python3` en lugar de `py`. Por ejemplo: `python3 -m venv .venv` y `source .venv/bin/activate`.

### 3a. MongoDB con Docker Engine (recomendada)

Instalación desde el repositorio oficial de Docker (en Ubuntu):

```bash
sudo apt install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
| sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
```

En **Debian**, sustituye `linux/ubuntu` por `linux/debian` en las dos URLs.

Para usar Docker sin `sudo`, añade tu usuario al grupo `docker` y **cierra y vuelve a abrir la sesión**:

```bash
sudo usermod -aG docker $USER
sudo systemctl enable --now docker
```

Igual que en Windows, MongoDB lo descarga `docker compose up -d` desde la carpeta `intranet2`.

### 3b. MongoDB Community Server instalado en el sistema (alternativa)

Repositorio oficial de MongoDB 8.0 para Ubuntu 22.04 (`jammy`) o 24.04 (`noble`):

```bash
sudo apt install -y gnupg curl
curl -fsSL https://www.mongodb.org/static/pgp/server-8.0.asc \
| sudo gpg -o /usr/share/keyrings/mongodb-server-8.0.gpg --dearmor

echo "deb [ arch=amd64,arm64 signed-by=/usr/share/keyrings/mongodb-server-8.0.gpg ] \
https://repo.mongodb.org/apt/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME")/mongodb-org/8.0 multiverse" \
| sudo tee /etc/apt/sources.list.d/mongodb-org-8.0.list

sudo apt update
sudo apt install -y mongodb-org
sudo systemctl enable --now mongod
```

El paquete `mongodb-org` ya incluye **mongosh**. MongoDB escucha en el puerto **27017**, así que en el `.env` de `intranet2` pon `MONGO_URI=mongodb://localhost:27017`.

Para Debian, consulta el repositorio correspondiente en <https://www.mongodb.com/docs/manual/administration/install-on-linux/>.

### 4. Opcionales

```bash
# VS Code
sudo snap install code --classic

# MongoDB Compass: descarga el .deb desde https://www.mongodb.com/try/download/compass
sudo apt install -y ./mongodb-compass_*_amd64.deb

# mongosh sin instalar el servidor (solo si usas la opción Docker)
# Requiere haber añadido el repositorio de MongoDB del paso 3b
sudo apt install -y mongodb-mongosh
```

---

## Comprobar la instalación

Ejecuta estos comandos en un terminal nuevo. Todos deben mostrar una versión y ninguno debe dar error.

| Comprobación | Windows (PowerShell) | Linux |
|---|---|---|
| Git | `git --version` | `git --version` |
| Python | `py --version` | `python3 --version` |
| pip | `py -m pip --version` | `python3 -m pip --version` |
| Docker (opción A) | `docker --version` y `docker compose version` | `docker --version` y `docker compose version` |
| Docker funcionando | `docker run --rm hello-world` | `docker run --rm hello-world` |
| MongoDB nativo (opción B) | `Get-Service MongoDB` | `systemctl status mongod` |
| mongosh (opcional) | `mongosh --eval "db.runCommand({ ping: 1 })"` | `mongosh --eval "db.runCommand({ ping: 1 })"` |

Con todo instalado, continúa con [apps/intranet2/backend/README.md](apps/intranet2/backend/README.md).

---
---

# web-publica2 (backend PHP)

Esta segunda parte explica qué programas hay que instalar para montar el backend de la web pública ([apps/web-publica2/backend](apps/web-publica2/backend)). Es una API en **PHP sin framework** con base de datos **MySQL o MariaDB**, como indica la memoria técnica.

Cuando estén instalados, sigue los pasos de montaje de [apps/web-publica2/backend/README.md](apps/web-publica2/backend/README.md): `.env`, arranque y pruebas.

---

## Resumen

Hay dos formas de montarlo y cada una necesita programas distintos:

- **Opción A (recomendada): todo en Docker.** La API (PHP + Apache) y MySQL corren en contenedores. Solo necesitas **Git y Docker**.
- **Opción B: PHP en tu equipo.** Necesitas PHP instalado y una base de datos: MySQL en Docker, o MySQL/MariaDB instalado en el sistema.

| Programa | Opción A | Opción B | Para qué sirve |
|---|---|---|---|
| **Git** | Sí | Sí | Clonar el repositorio. |
| **Docker** (Docker Desktop o Docker Engine con Compose) | Sí | Opcional | Levanta la API y MySQL (`docker compose up -d --build`), o solo MySQL (`docker compose up -d database`). |
| **PHP 8.1 o superior** con las extensiones `pdo_mysql`, `mbstring`, `fileinfo` y `openssl` | No | Sí | Ejecutar la API con `php -S`, el script `bin/setup.php` y las pruebas. |
| **MariaDB 10.6+ o MySQL 8** instalado en el sistema | No | Solo si no usas Docker para la base de datos | Base de datos de la web pública. |
| **Cliente de base de datos** (MySQL Workbench, DBeaver o la consola `mysql`/`mariadb`) | Opcional | Opcional | Ver las tablas. |
| **Visual Studio Code** | Opcional | Opcional | Editor de código. |

> Este backend **no usa Composer ni Node.js**: no tiene dependencias de terceros, porque las clases se cargan con un autoloader propio. Tampoco necesitas Python ni MongoDB, que son de la intranet.

---

## Windows (10 u 11)

Igual que en la primera parte: ejecuta los comandos en **PowerShell** (como **administrador** para Docker y WSL) y, después de cada instalación, **cierra y vuelve a abrir PowerShell** para que se actualice el `PATH`.

> **Importante:** lanza `docker compose` desde **PowerShell**. Desde Git Bash, Compose puede fallar al construir la imagen con el error `failed to execute bake`.

### 1. Git

```powershell
winget install --id Git.Git -e
```

### 2. Docker Desktop (opción A, u opción B con MySQL en Docker)

Docker Desktop necesita **WSL 2**. En PowerShell **como administrador**:

```powershell
wsl --install
```

**Reinicia el equipo** y después instala Docker Desktop:

```powershell
winget install --id Docker.DockerDesktop -e
```

Abre **Docker Desktop** y espera a que indique *Engine running*. Las imágenes de PHP y MySQL no se instalan aparte: las descarga `docker compose up -d --build` desde la carpeta `apps/web-publica2/backend`.

### 3. PHP (opción B)

```powershell
winget install --id PHP.PHP.8.5 -e
```

También sirven `PHP.PHP.8.4` o `PHP.PHP.8.3`. Cierra y vuelve a abrir PowerShell y comprueba que funciona con `php -v`.

PHP para Windows viene **con las extensiones desactivadas**. Este bloque crea el `php.ini` si no existe y activa las cuatro que necesita el backend. Ejecútalo una sola vez:

```powershell
$phpExe = Get-Item (Get-Command php).Source
if ($phpExe.LinkType) { $phpExe = Get-Item ($phpExe.Target | Select-Object -First 1) }
$phpDir = $phpExe.DirectoryName
$ini = Join-Path $phpDir 'php.ini'
if (-not (Test-Path $ini)) {
  $template = 'php.ini-development', 'php.ini-production' |
    ForEach-Object { Join-Path $phpDir $_ } | Where-Object { Test-Path $_ } | Select-Object -First 1
  Copy-Item $template $ini
}
$extDir = Join-Path $phpDir 'ext'
(Get-Content $ini) `
  -replace '^;?\s*extension_dir\s*=\s*"ext"\s*$', "extension_dir = `"$extDir`"" `
  -replace '^;(extension=(pdo_mysql|mbstring|fileinfo|openssl))\s*$', '$1' |
  Set-Content -Encoding ascii $ini
php -m | Select-String -Pattern '^(pdo_mysql|mbstring|fileinfo|openssl)$'
```

Las cuatro extensiones deben aparecer en la salida. Si prefieres hacerlo a mano, abre el `php.ini` de la carpeta de PHP, quita el `;` inicial de las líneas `extension=pdo_mysql`, `extension=mbstring`, `extension=fileinfo` y `extension=openssl`, y pon en `extension_dir` la ruta completa de la carpeta `ext`.

### 4. MariaDB instalado en el sistema (opción B sin Docker)

```powershell
winget install --id MariaDB.Server -e
```

Se instala como servicio de Windows y escucha en el puerto **3306**. Para comprobar y arrancar el servicio:

```powershell
Get-Service -Name MariaDB*
Start-Service -Name MariaDB*
```

La consola de MariaDB no se añade al `PATH`. Para abrirla y crear la base de datos (las sentencias SQL están en el README del backend):

```powershell
& (Get-ChildItem "C:\Program Files\MariaDB*\bin\mariadb.exe" | Select-Object -First 1).FullName -u root -p
```

Si no definiste contraseña de root durante la instalación, pulsa Enter cuando te la pida.

> En el `.env` de `web-publica2` pon `DB_PORT=3306`. La plantilla trae el puerto **3307**, que es el del MySQL de Docker.

### 5. Opcionales

```powershell
winget install --id Oracle.MySQLWorkbench -e        # MySQL Workbench (cliente gráfico)
winget install --id DBeaver.DBeaver.Community -e    # DBeaver (cliente gráfico alternativo)
winget install --id Microsoft.VisualStudioCode -e   # VS Code
```

---

## Linux (Ubuntu 22.04 / 24.04 y Debian)

Los comandos usan `apt` y `sudo`. Para otras distribuciones, cambia `apt` por el gestor correspondiente (`dnf` en Fedora, `pacman` en Arch).

Primero actualiza el índice de paquetes:

```bash
sudo apt update
```

### 1. Git y curl

```bash
sudo apt install -y git curl
```

### 2. Docker Engine (opción A, u opción B con MySQL en Docker)

Son los mismos pasos que en la primera parte (en Debian, sustituye `linux/ubuntu` por `linux/debian` en las dos URLs):

```bash
sudo apt install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
| sudo tee /etc/apt/sources.list.d/docker.list > /dev/null

sudo apt update
sudo apt install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker $USER
sudo systemctl enable --now docker
```

**Cierra y vuelve a abrir la sesión** para usar Docker sin `sudo`. Si ya instalaste Docker para la intranet, sáltate este paso.

### 3. PHP y sus extensiones (opción B)

```bash
sudo apt install -y php-cli php-mysql php-mbstring php-xml
```

Ubuntu 22.04 trae PHP 8.1, Ubuntu 24.04 trae PHP 8.3 y Debian 12 trae PHP 8.2. Todas sirven. `php-mysql` aporta `pdo_mysql`; `fileinfo` y `openssl` ya vienen incluidas. `php-xml` solo lo usan las pruebas (para validar el `sitemap.xml`).

Comprueba las extensiones:

```bash
php -m | grep -E '^(pdo_mysql|mbstring|fileinfo|openssl)$'
```

### 4. MariaDB instalado en el sistema (opción B sin Docker)

```bash
sudo apt install -y mariadb-server mariadb-client
sudo systemctl enable --now mariadb
```

MariaDB escucha en el puerto **3306**. En Ubuntu y Debian, root entra sin contraseña desde `sudo`. Abre la consola así para crear la base de datos (las sentencias SQL están en el README del backend):

```bash
sudo mariadb
```

Si prefieres MySQL en lugar de MariaDB, instala `mysql-server` y entra con `sudo mysql`. Los dos funcionan igual con este backend.

> En el `.env` de `web-publica2` pon `DB_PORT=3306`. La plantilla trae el puerto **3307**, que es el del MySQL de Docker.

### 5. Opcionales

```bash
sudo snap install code --classic          # VS Code
sudo snap install dbeaver-ce              # DBeaver (cliente gráfico)
```

---

## Comprobar la instalación

Ejecuta estos comandos en un terminal nuevo. Todos deben mostrar una versión o un resultado, sin errores.

| Comprobación | Windows (PowerShell) | Linux |
|---|---|---|
| Git | `git --version` | `git --version` |
| Docker (opción A) | `docker --version` y `docker compose version` | `docker --version` y `docker compose version` |
| Docker funcionando | `docker run --rm hello-world` | `docker run --rm hello-world` |
| PHP (opción B) | `php -v` | `php -v` |
| Extensiones de PHP (opción B) | `php -m \| Select-String pdo_mysql` | `php -m \| grep pdo_mysql` |
| MariaDB nativo (opción B) | `Get-Service -Name MariaDB*` | `systemctl status mariadb` |

Con todo instalado, continúa con [apps/web-publica2/backend/README.md](apps/web-publica2/backend/README.md).
