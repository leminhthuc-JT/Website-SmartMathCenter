FROM php:8.3-cli
RUN apt-get update && apt-get install -y git unzip libssl-dev libzip-dev libonig-dev libcurl4-openssl-dev && docker-php-ext-install zip mbstring curl && pecl install mongodb redis && docker-php-ext-enable mongodb redis
RUN printf 'upload_max_filesize=5M\npost_max_size=7M\n' > /usr/local/etc/php/conf.d/coursework.ini
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY . .
RUN composer install --no-interaction --prefer-dist && cp .env.example .env && php artisan key:generate
CMD ["php","artisan","serve","--host=0.0.0.0","--port=8000"]
