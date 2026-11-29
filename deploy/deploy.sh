#!/usr/bin/env bash
# النشر/التحديث على السيرفر: يُشغَّل من /opt/roydigi-pos بعد نقل الكود إلى app/
set -euo pipefail
cd "$(dirname "$0")"

# أسرار القاعدة تُولَّد هنا مرة واحدة ولا تغادر السيرفر
if [ ! -f .env ]; then
  umask 077
  printf 'SITE_DOMAIN=%s\nDB_PASSWORD=%s\nDB_ROOT_PASSWORD=%s\n' "${SITE_DOMAIN:-pos.roydigi.com}" "$(openssl rand -hex 20)" "$(openssl rand -hex 20)" > .env
fi
set -a; . ./.env; set +a

if [ ! -f app/.env ]; then
  sed -e "s|^APP_ENV=.*|APP_ENV=production|" -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
      -e "s|^APP_URL=.*|APP_URL=https://${SITE_DOMAIN}|" -e "s|^LOG_LEVEL=.*|LOG_LEVEL=warning|" \
      -e "s|^LOG_STACK=.*|LOG_STACK=daily|" \
      -e "s|^DB_HOST=.*|DB_HOST=db|" -e "s|^DB_DATABASE=.*|DB_DATABASE=roydigi_pos|" \
      -e "s|^DB_USERNAME=.*|DB_USERNAME=roydigi|" -e "s|^DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD}|" \
      -e "s|^MAIL_FROM_ADDRESS=.*|MAIL_FROM_ADDRESS=\"no-reply@roydigi.com\"|" \
      app/.env.example > app/.env
  chmod 640 app/.env
fi

docker compose build app
docker compose up -d db
RUN="docker compose run --rm -T app"
$RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress
grep -q '^APP_KEY=base64' app/.env || $RUN php artisan key:generate --force
$RUN php artisan migrate --force
$RUN php artisan storage:link 2>/dev/null || true
$RUN php artisan optimize
$RUN sh -c 'chown -R www-data:www-data storage bootstrap/cache && chgrp www-data .env'
docker compose up -d
docker compose restart queue scheduler
docker compose exec -T web nginx -s reload # إعداد nginx ملف مربوط: التعديل يحتاج إعادة تحميل
docker compose ps --format '{{.Service}} {{.State}}'
