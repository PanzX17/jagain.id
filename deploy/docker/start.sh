#!/bin/sh
set -e
cd /var/www/html

export PORT="${PORT:-7860}"
echo "Listen ${PORT}" > /etc/apache2/ports.conf

if [ -n "$SPACE_HOST" ]; then
    export APP_URL="${APP_URL:-https://${SPACE_HOST}}"
    export APP_ENV="${APP_ENV:-production}"
    export APP_DEBUG="${APP_DEBUG:-false}"
    export TRUST_PROXIES="${TRUST_PROXIES:-true}"
    export LOG_CHANNEL="${LOG_CHANNEL:-stderr}"
    export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
    export DB_DATABASE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    export SESSION_DRIVER="${SESSION_DRIVER:-database}"
    export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}"
    export CACHE_STORE="${CACHE_STORE:-database}"
    export QUEUE_CONNECTION="${QUEUE_CONNECTION:-database}"
else
    # Render mengisi RENDER_EXTERNAL_URL otomatis
    export APP_URL="${APP_URL:-$RENDER_EXTERNAL_URL}"
fi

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

if [ "$(id -u)" = "0" ]; then
    # folder database ikut diberikan: SQLite menulis file jurnal di sebelah databasenya
    chown -R www-data:www-data storage bootstrap/cache database
    QUEUE_CMD="runuser -u www-data -- php artisan queue:work --tries=1 --max-time=3600 --sleep=5"
else
    QUEUE_CMD="php artisan queue:work --tries=1 --max-time=3600 --sleep=5"
fi

/opt/venv/bin/python -m uvicorn backend.main:app --host 127.0.0.1 --port 5000 &

# Dipakai fitur pemindaian website (RunSiteScan)
(while true; do $QUEUE_CMD; sleep 2; done) &

# Cek kesehatan website terhubung tiap menit
(while true; do php artisan schedule:run >/dev/null 2>&1; sleep 60; done) &

exec apache2-foreground
