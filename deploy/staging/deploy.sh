#!/usr/bin/env bash
# نشر بيئة التجربة أو تحديثها (TAS-3100): يُشغَّل من /opt/roydigi-pos-staging بعد نقل الكود إلى app/
# يحتاج الإنتاج قائمًا في /opt/roydigi-pos (صورة PHP وخادم MySQL وCaddy وشبكته).
# الأسماء: STAGING_HOSTS في .env هنا = "pos admin store menu mcp med pay" بالترتيب (سطر واحد بمسافات).
set -euo pipefail
cd "$(dirname "$0")"
PROD=/opt/roydigi-pos

if [ ! -f .env ]; then
  umask 077
  printf 'DB_PASSWORD=%s\nSTAGING_HOSTS="%s"\n' "$(openssl rand -hex 20)" \
    "pos-test.lfeen.com adminpos-test.lfeen.com store-test.lfeen.com menu-test.lfeen.com msps-test.lfeen.com med-test.lfeen.com" > .env
fi
set -a; . ./.env; set +a
read -r H_POS H_ADMIN H_STORE H_MENU H_MCP H_MED H_PAY <<< "$STAGING_HOSTS"

# nginx التجربة = nginx الإنتاج نفسه، يمرر PHP إلى s-app، ويمنع الفهرسة
sed -e 's|fastcgi_pass app:9000;|fastcgi_pass s-app:9000;|' \
    -e 's|server_tokens off;|server_tokens off;\n    location = /robots.txt { default_type text/plain; return 200 "User-agent: *\\nDisallow: /\\n"; }|' \
    "$PROD/nginx.conf" > nginx.conf

# قاعدة ومستخدم مستقلان على خادم MySQL الإنتاج: المستخدم staging لا يرى إلا roydigi_pos_staging
(cd "$PROD" && docker compose exec -T db sh -c 'exec mysql -uroot -p"$MYSQL_ROOT_PASSWORD"' 2>/dev/null) <<SQL
CREATE DATABASE IF NOT EXISTS roydigi_pos_staging CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER IF NOT EXISTS 'staging'@'%' IDENTIFIED BY '${DB_PASSWORD}';
ALTER USER 'staging'@'%' IDENTIFIED BY '${DB_PASSWORD}';
GRANT ALL PRIVILEGES ON roydigi_pos_staging.* TO 'staging'@'%';
FLUSH PRIVILEGES;
SQL

FIRST=0
if [ ! -s app/.env ]; then
  FIRST=1
  sed -e "s|^APP_ENV=.*|APP_ENV=staging|" -e "s|^APP_DEBUG=.*|APP_DEBUG=false|" \
      -e "s|^APP_URL=.*|APP_URL=https://${H_POS}|" -e "s|^LOG_LEVEL=.*|LOG_LEVEL=info|" -e "s|^LOG_STACK=.*|LOG_STACK=daily|" \
      -e "s|^DB_CONNECTION=.*|DB_CONNECTION=mysql|" -e "s|^#* *DB_HOST=.*|DB_HOST=db|" -e "s|^#* *DB_PORT=.*|DB_PORT=3306|" \
      -e "s|^#* *DB_DATABASE=.*|DB_DATABASE=roydigi_pos_staging|" -e "s|^#* *DB_USERNAME=.*|DB_USERNAME=staging|" -e "s|^#* *DB_PASSWORD=.*|DB_PASSWORD=${DB_PASSWORD}|" \
      -e "s|^MAIL_MAILER=.*|MAIL_MAILER=log|" \
      -e "s|^BRAND_HOST_POS=.*|BRAND_HOST_POS=${H_POS}|" -e "s|^BRAND_HOST_ADMIN=.*|BRAND_HOST_ADMIN=${H_ADMIN}|" \
      -e "s|^BRAND_HOST_STORE=.*|BRAND_HOST_STORE=${H_STORE}|" -e "s|^BRAND_HOST_MENU=.*|BRAND_HOST_MENU=${H_MENU}|" \
      -e "s|^BRAND_HOST_MCP=.*|BRAND_HOST_MCP=${H_MCP}|" -e "s|^BRAND_HOST_MED=.*|BRAND_HOST_MED=${H_MED}|" \
      -e "s|^BRAND_HOST_PAY=.*|BRAND_HOST_PAY=${H_PAY:-}|" -e "s|^BRAND_LEGACY_HOSTS=.*|BRAND_LEGACY_HOSTS=|" \
      app/.env.example > app/.env.new
  # بوابات الدفع على بيئة التجربة دائمًا، وشارة «بيئة التجربة» وnoindex (config/platform.php)
  printf '\nPLATFORM_SANDBOX=true\nPOS_DOMAIN_IP=%s\n' "$(grep -E '^POS_DOMAIN_IP=' "$PROD/app/.env" | cut -d= -f2)" >> app/.env.new
  chmod 640 app/.env.new && mv app/.env.new app/.env
fi

RUN="docker compose run --rm -T --no-deps s-app"
$RUN composer install --no-dev --optimize-autoloader --no-interaction --no-progress
grep -q '^APP_KEY=base64' app/.env || $RUN php artisan key:generate --force
$RUN php artisan migrate --force
# أول مرة فقط: بيانات التجربة (حسابات الدخول التجريبية في README)، لا بيانات الإنتاج
if [ "$FIRST" = 1 ]; then
  $RUN php artisan db:seed --force
  # كلمات مرور التجربة المعروفة في المستودع تُستبدل بعشوائية، وتُحفظ هنا فقط (credentials.txt، للمالك)
  umask 077
  $RUN php artisan tinker --execute '
    foreach ([\App\Models\PlatformAdmin::class, \App\Models\User::class] as $m) {
      foreach ($m::where("email", "like", "%@sabeel.test")->get() as $u) {
        $p = \Illuminate\Support\Str::password(16, symbols: false); $u->forceFill(["password" => $p])->save();
        echo class_basename($m), " ", $u->email, " ", $p, PHP_EOL;
      }
    }' > credentials.txt
fi
$RUN php artisan storage:link 2>/dev/null || true
$RUN php artisan optimize
$RUN sh -c 'chown -R www-data:www-data storage bootstrap/cache && chgrp www-data .env'
docker compose up -d
docker compose restart s-queue s-scheduler
docker compose exec -T s-web nginx -s reload
docker compose ps --format '{{.Service}} {{.State}}'
