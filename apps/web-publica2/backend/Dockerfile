FROM php:8.5-apache

# pdo_mysql para MySQL/MariaDB; Apache sirve solo la carpeta public/.
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers

COPY docker/apache-vhost.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/web-publica2.ini
COPY docker/entrypoint.sh /usr/local/bin/web-publica2-entrypoint

WORKDIR /var/www/backend
COPY . /var/www/backend

RUN chmod +x /usr/local/bin/web-publica2-entrypoint \
    && mkdir -p storage/documents \
    && chown -R www-data:www-data storage

EXPOSE 80

# Prepara la base de datos (migraciones y administrador inicial) y arranca Apache.
ENTRYPOINT ["web-publica2-entrypoint"]
CMD ["apache2-foreground"]
