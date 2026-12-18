FROM node:24-bookworm AS node
FROM composer:2 AS composer
FROM php:8.4-apache-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
    ca-certificates curl git openssh-client sudo vim zip \
    libfreetype6-dev libicu-dev libjpeg62-turbo-dev libldap2-dev \
    libpng-dev libpq-dev libsqlite3-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-configure ldap --with-libdir=lib/$(uname -m)-linux-gnu/ \
    && docker-php-ext-install -j$(nproc) exif gd intl ldap mysqli opcache pdo_mysql pdo_pgsql pdo_sqlite pgsql zip \
    && pecl install apcu-5.1.24 xdebug \
    && docker-php-ext-enable apcu xdebug \
    && rm -rf /var/lib/apt/lists/*

RUN apt-get update && apt-get install -y --no-install-recommends unzip \
    && rm -rf /var/lib/apt/lists/*

RUN useradd --create-home --shell /bin/bash developer \
    && echo 'developer ALL=(root) NOPASSWD:ALL' > /etc/sudoers.d/developer \
    && chmod 0440 /etc/sudoers.d/developer \
    && sed -i -e 's/APACHE_RUN_USER:=www-data/APACHE_RUN_USER:=developer/' -e 's/APACHE_RUN_GROUP:=www-data/APACHE_RUN_GROUP:=developer/' /etc/apache2/envvars

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/ /usr/local/lib/node_modules/
RUN ln -s /usr/local/lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm \
    && ln -s /usr/local/lib/node_modules/npm/bin/npx-cli.js /usr/local/bin/npx
COPY --from=composer /usr/bin/composer /usr/local/bin/composer

COPY .devcontainer/php/php.ini /usr/local/etc/php/conf.d/custom.ini
COPY .devcontainer/php/xdebug.ini /usr/local/etc/php/apache-xdebug.ini
COPY .devcontainer/apache/localhost.conf /etc/apache2/sites-available/localhost.conf
COPY .devcontainer/apache/start-apache /usr/local/bin/start-apache
COPY .devcontainer/apache/stop-apache /usr/local/bin/stop-apache

RUN mkdir -p /usr/local/etc/php/apache-conf.d \
    && sed 's/^xdebug.mode = debug$/xdebug.mode = coverage/' /usr/local/etc/php/apache-xdebug.ini > /usr/local/etc/php/conf.d/docker-php-ext-xdebug.ini \
    && sed -e '/^zend_extension=/d' -e 's/xdebug.client_host=host.docker.internal/xdebug.client_host=127.0.0.1/' /usr/local/etc/php/apache-xdebug.ini > /usr/local/etc/php/apache-conf.d/xdebug.ini \
    && chmod +x /usr/local/bin/start-apache /usr/local/bin/stop-apache \
    && openssl genrsa -out /etc/apache2/conf-enabled/localhost.key 3072 \
    && openssl req -new -out /tmp/localhost.csr -sha256 -key /etc/apache2/conf-enabled/localhost.key -subj '/C=DE/ST=BY/L=Ingolstadt/O=Jazzfreunde Ingolstadt e.V./CN=localhost' -addext 'subjectAltName=DNS:localhost,IP:127.0.0.1' \
    && openssl x509 -req -in /tmp/localhost.csr -days 365 -signkey /etc/apache2/conf-enabled/localhost.key -copy_extensions copy -out /etc/apache2/conf-enabled/localhost.cert -outform PEM \
    && a2dissite 000-default.conf \
    && a2ensite localhost \
    && a2enmod rewrite expires ssl headers
