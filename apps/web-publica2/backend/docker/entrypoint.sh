#!/bin/sh
set -e

# El volumen de documentos puede montarse vacío y con otro propietario.
mkdir -p /var/www/backend/storage/documents
chown -R www-data:www-data /var/www/backend/storage

# Migraciones y administrador inicial. Si falla, el contenedor no arranca
# y el motivo queda en: docker compose logs api
php /var/www/backend/bin/setup.php

exec "$@"
