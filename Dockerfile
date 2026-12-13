# Môi trường chạy local: PHP 8.3 + GD (xử lý ảnh), pdo_mysql, zip và ffmpeg (ghép video).
# Mã nguồn được mount từ máy vào /app nên không COPY vào image.
FROM php:8.3-cli

RUN apt-get update \
    && apt-get install -y --no-install-recommends ffmpeg unzip libpng-dev libjpeg62-turbo-dev libwebp-dev libfreetype6-dev libzip-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-freetype \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
