FROM php:8.4-fpm-bookworm

COPY --from=mlocati/php-extension-installer /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions bcmath ftp gd intl opcache pdo_mysql pdo_pgsql redis soap sockets xsl zip @composer \
    && apt-get update && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*

COPY php.ini /usr/local/etc/php/conf.d/postgento.ini

# The files of the shop come from the host, so PHP works with the user id of their owner
ARG HOST_UID=1000
RUN usermod -u "${HOST_UID}" www-data \
    && install -d -o www-data -g www-data /var/www/.composer /var/www/postgento

WORKDIR /var/www/postgento
