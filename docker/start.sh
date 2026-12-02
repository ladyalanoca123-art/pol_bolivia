#!/bin/sh
# Arranque del sistema en Render: prepara la caché, aplica las migraciones pendientes y abre Apache.
set -e
cd /var/www/html

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Solo aplica migraciones nuevas; no borra datos.
php artisan migrate --force

chown -R www-data:www-data storage bootstrap/cache

exec apache2-foreground
