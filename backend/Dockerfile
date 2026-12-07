FROM php:8.3-cli-alpine

# curl, dom, mbstring, simplexml, xml, xmlreader, xmlwriter sudah built-in di php:8.3-cli-alpine.
# Hanya bcmath, pcntl, pdo_mysql, dan zip yang perlu di-install.
RUN apk add --no-cache \
    ca-certificates \
    curl \
    git \
    libzip-dev \
    mysql-client \
    unzip \
    zip \
    && docker-php-ext-install -j$(nproc) \
    bcmath \
    pcntl \
    pdo_mysql \
    zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

COPY . .

RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views \
    storage/logs bootstrap/cache \
    && chmod -R ug+rwX storage bootstrap/cache

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]

