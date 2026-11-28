# بيئة PHP لتشغيل الموقع والطوابير والجدولة (الكود يُركَّب من ../app)
FROM php:8.3-fpm-bookworm
COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql gd intl zip bcmath exif opcache pcntl \
 && apt-get update && apt-get install -y --no-install-recommends unzip git default-mysql-client \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
COPY php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
WORKDIR /var/www/html
