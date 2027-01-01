# بيئة PHP لتشغيل الموقع والطوابير والجدولة (الكود يُركَّب من ../app)
FROM php:8.3-fpm-bookworm
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql gd intl zip bcmath exif opcache pcntl \
 && apt-get update && apt-get install -y --no-install-recommends unzip git default-mysql-client \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
# esbuild (ملف تنفيذي مستقل، بلا node) يخفّض سكربتات الصفحات للمحركات القديمة (App\Support\LegacyScripts، TAS-3483)
ARG ESBUILD_VERSION=0.28.2
RUN arch="$(dpkg --print-architecture)"; case "$arch" in amd64) arch=x64;; esac \
 && curl -fsSL "https://registry.npmjs.org/@esbuild/linux-$arch/-/linux-$arch-$ESBUILD_VERSION.tgz" | tar -xz -C /tmp \
 && install -m 0755 /tmp/package/bin/esbuild /usr/local/bin/esbuild && rm -rf /tmp/package && esbuild --version
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
WORKDIR /var/www/html
