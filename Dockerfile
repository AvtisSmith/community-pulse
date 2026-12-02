FROM php:8.4-apache

RUN docker-php-ext-install pdo_mysql \
    && install -d -o www-data -g www-data -m 0700 /var/lib/astra-community/sessions

WORKDIR /var/www/html
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/community.ini
COPY src/ src/
COPY public/ public/
COPY database/ database/
COPY bin/ bin/
