FROM php:8.4-apache

# Extensión necesaria para la conexión MySQLi utilizada por EduInnovate.
RUN docker-php-ext-install mysqli

# Configuración de Apache para el entorno local.
COPY docker/apache-security.conf /etc/apache2/conf-available/eduinnovate-security.conf
RUN a2enconf eduinnovate-security
