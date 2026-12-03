#!/usr/bin/env bash

set -Eeuo pipefail

export COMPOSER_ALLOW_SUPERUSER=1

app_dir="${BOOTCADEMY_APP_DIR:-/var/www/bootcademy}"
maintenance_enabled=false

if [[ "${EUID}" -ne 0 ]]; then
    printf 'Bootcademy production deployments must run as root.\n' >&2
    exit 1
fi

cd "${app_dir}"

test -f .env
test -d .git

if [[ "$(git branch --show-current)" != main ]]; then
    printf 'Production must deploy from the main branch.\n' >&2
    exit 1
fi

if [[ -n "$(git status --porcelain --untracked-files=normal)" ]]; then
    printf 'Refusing to deploy a dirty production working tree.\n' >&2
    git status --short >&2
    exit 1
fi

if [[ "$(git rev-parse HEAD)" != "$(git rev-parse origin/main)" ]]; then
    printf 'Production HEAD must exactly match GitHub origin/main.\n' >&2
    exit 1
fi

restore_application() {
    if [[ "${maintenance_enabled}" == true ]]; then
        php artisan up --no-interaction || true
    fi
}

trap restore_application EXIT

php artisan down --retry=60 --no-interaction
maintenance_enabled=true

composer install \
    --no-dev \
    --no-interaction \
    --prefer-dist \
    --optimize-autoloader \
    --classmap-authoritative

npm ci --no-audit --no-fund
php artisan wayfinder:generate --with-form --no-interaction
npm run build

php artisan migrate --force --no-interaction
php artisan db:seed --class=PlanSeeder --force --no-interaction
php artisan storage:link --no-interaction || true
php artisan optimize

chown -R root:root "${app_dir}"
chown -R www-data:www-data "${app_dir}/storage" "${app_dir}/bootstrap/cache"
find "${app_dir}/storage" "${app_dir}/bootstrap/cache" -type d -exec chmod 0770 {} +
find "${app_dir}/storage" "${app_dir}/bootstrap/cache" -type f -exec chmod 0660 {} +
chown root:www-data "${app_dir}/.env"
chmod 0640 "${app_dir}/.env"

nginx -t
systemctl restart php8.4-fpm.service bootcademy-queue.service
systemctl reload nginx.service
systemctl is-active --quiet \
    nginx.service \
    php8.4-fpm.service \
    mysql.service \
    redis-server.service \
    bootcademy-queue.service \
    bootcademy-scheduler.timer

php artisan up --no-interaction
maintenance_enabled=false
trap - EXIT

printf 'Bootcademy deployed at commit %s.\n' "$(git rev-parse --short HEAD)"
