#!/bin/sh
mkdir -p /var/www/html/uploads/products
chown -R www-data:www-data /var/www/html/uploads
exec docker-php-entrypoint "$@"
