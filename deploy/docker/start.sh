#!/bin/sh
set -e
cd /var/www/html

export PORT="${PORT:-10000}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf

# Render mengisi RENDER_EXTERNAL_URL otomatis
export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
# Tanpa APP_KEY, buat baru tiap start (sesi login ikut hilang, sama seperti database SQLite)
if [ -z "$APP_KEY" ]; then
    export APP_KEY="base64:$(head -c 32 /dev/urandom | base64)"
fi
if [ "$DB_CONNECTION" = "sqlite" ]; then
    touch "$DB_DATABASE"
fi

php artisan migrate --force
php artisan jagain:admin
php artisan config:cache
php artisan view:cache
# folder database ikut diberikan: SQLite menulis file jurnal di sebelah databasenya
chown -R www-data:www-data storage bootstrap/cache database

/opt/venv/bin/python -m uvicorn backend.main:app --host 127.0.0.1 --port 5000 &

# Dipakai fitur pemindaian website (RunSiteScan)
(while true; do runuser -u www-data -- php artisan queue:work --tries=1 --max-time=3600 --sleep=5; sleep 2; done) &

exec apache2-foreground
