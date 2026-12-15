# syntax=docker/dockerfile:1

# CryptoInvestment: una sola imagen para el servidor web y el programador de tareas.
# La clave de CoinMarketCap NUNCA se copia a la imagen: llega como variable de entorno al ejecutar.

# --- 1. Frontend: compila Tailwind, Chart.js y los módulos JS con Vite --------------------------
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./

# El lock se generó con npm 11; el npm 10 que trae la imagen lo rechaza por la dependencia opcional
# @laravel/multiplex (no se usa en la app). Se usa la misma versión mayor para que `npm ci` lo acepte.
RUN npm install -g npm@11.6.2 --no-audit --no-fund \
    && npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources
RUN npm run build


# --- 2. Aplicación PHP ---------------------------------------------------------------------------
FROM php:8.4-cli-alpine

RUN apk add --no-cache unzip \
    && docker-php-ext-install pdo_mysql

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Dependencias primero, para aprovechar la caché de capas si solo cambia el código.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .
COPY --from=assets /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev --no-interaction \
    && chmod +x docker/entrypoint.sh

# `php artisan serve` con varios procesos para atender en paralelo el polling y la gráfica.
ENV PHP_CLI_SERVER_WORKERS=4

EXPOSE 8000

ENTRYPOINT ["docker/entrypoint.sh"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000", "--no-reload"]
