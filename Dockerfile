FROM php:8.2-apache
RUN docker-php-ext-install pdo pdo_mysql mysqli && a2enmod rewrite
COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html
ENV PORT=3000
CMD sh -c "sed -i 's/Listen 80/Listen ${PORT}/g' /etc/apache2/ports.conf && sed -i 's/:80/:${PORT}/g' /etc/apache2/sites-available/000-default.conf && apache2-foreground"