#!/bin/sh
set -e
cd /var/www/html

export PORT="${PORT:-10000}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf

php artisan migrate --force
php artisan jagain:admin
php artisan config:cache
php artisan view:cache
chown -R www-data:www-data storage bootstrap/cache

/opt/venv/bin/python -m uvicorn backend.main:app --host 127.0.0.1 --port 5000 &

# Dipakai fitur pemindaian website (RunSiteScan)
(while true; do runuser -u www-data -- php artisan queue:work --tries=1 --max-time=3600 --sleep=5; sleep 2; done) &

exec apache2-foreground
