FROM php:8.4-apache

RUN docker-php-ext-install pdo_mysql

WORKDIR /var/www/html
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY src/ src/
COPY public/ public/
