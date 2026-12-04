FROM php:8.4-fpm-alpine

# Instalar dependencias del sistema y extensiones de PHP necesarias para PostgreSQL y Cloudflare R2
RUN apk add --no-cache \
    postgresql-dev \
    libzip-dev \
    zip \
    unzip \
    curl \
    icu-dev \
    oniguruma-dev \
    linux-headers \
    && docker-php-ext-install \
    pdo_pgsql \
    pgsql \
    zip \
    bcmath \
    intl \
    pcntl \
    opcache

# Instalar Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configurar directorio de trabajo
WORKDIR /var/www/html

EXPOSE 9000

CMD ["php-fpm"]
