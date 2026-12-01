FROM composer:2 AS composer

FROM php:8.2-apache AS app
RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-venv unzip libonig-dev \
    && docker-php-ext-install pdo_mysql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY deploy/docker/requirements.txt /tmp/requirements.txt
RUN python3 -m venv /opt/venv && /opt/venv/bin/pip install --no-cache-dir -r /tmp/requirements.txt

COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY . .
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader

FROM node:22-slim AS assets
WORKDIR /build
COPY package.json package-lock.json ./
RUN npm ci
COPY --from=app /var/www/html/vendor ./vendor
COPY vite.config.js ./
COPY resources ./resources
COPY public ./public
RUN npm run build

FROM app
# Nilai bawaan hosting, jadi cukup ADMIN_EMAIL dan ADMIN_PASSWORD yang diisi. Bisa ditimpa dari panel hosting.
ENV APP_ENV=production APP_DEBUG=false TRUST_PROXIES=true LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite DB_DATABASE=/var/www/html/database/database.sqlite \
    SESSION_DRIVER=database SESSION_SECURE_COOKIE=true CACHE_STORE=database QUEUE_CONNECTION=database
COPY --from=assets /build/public/build ./public/build
COPY deploy/docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY deploy/docker/start.sh /usr/local/bin/start.sh
RUN sed -i 's/\r$//' /usr/local/bin/start.sh \
    && chmod +x /usr/local/bin/start.sh \
    && useradd -m -u 1000 user \
    && sed -i 's/APACHE_RUN_USER=www-data/APACHE_RUN_USER=user/g; s/APACHE_RUN_GROUP=www-data/APACHE_RUN_GROUP=user/g' /etc/apache2/envvars \
    && echo 'ServerName localhost' >> /etc/apache2/apache2.conf \
    && mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/training database \
        /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
    && chown -R user:user /var/www/html /etc/apache2/ports.conf /var/run/apache2 /var/lock/apache2 /var/log/apache2 \
    # 512 MB di paket gratis: batasi jumlah proses Apache
    && printf '<IfModule mpm_prefork_module>\nStartServers 2\nMinSpareServers 1\nMaxSpareServers 3\nMaxRequestWorkers 6\n</IfModule>\n' > /etc/apache2/mods-available/mpm_prefork.conf

USER user
EXPOSE 7860

CMD ["start.sh"]
