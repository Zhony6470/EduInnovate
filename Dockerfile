FROM php:8.4-apache

# Extensión necesaria para la conexión MySQLi utilizada por EduInnovate.
# mod_rewrite permite proteger los paneles sin cambiar sus URL actuales.
RUN docker-php-ext-install mysqli && a2enmod rewrite

# Configuración de Apache para el entorno local.
COPY docker/apache-security.conf /etc/apache2/conf-available/eduinnovate-security.conf
RUN a2enconf eduinnovate-security
