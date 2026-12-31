FROM php:8.3-apache

# pdo_mysql is needed to talk to MySQL
RUN docker-php-ext-install pdo pdo_mysql

# open index.html first when someone visits the site root
# and never run php files that are inside the uploads folder
RUN printf 'DirectoryIndex index.html index.php\n<Directory /var/www/html/uploads>\n    php_admin_flag engine off\n    Options -Indexes\n</Directory>\n' > /etc/apache2/conf-available/wrms.conf \
    && a2enconf wrms

COPY php.ini /usr/local/etc/php/conf.d/wrms.ini

# makes sure apache is allowed to write uploaded product photos
COPY entrypoint.sh /usr/local/bin/wrms-entrypoint.sh
RUN chmod +x /usr/local/bin/wrms-entrypoint.sh

ENTRYPOINT ["/usr/local/bin/wrms-entrypoint.sh"]
CMD ["apache2-foreground"]
