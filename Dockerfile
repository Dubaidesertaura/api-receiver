FROM php:8.2-apache
COPY api-receiver.php /var/www/html/
RUN mkdir -p /var/www/html/images /var/www/html/videos \
    && chmod 777 /var/www/html/images /var/www/html/videos
EXPOSE 80
