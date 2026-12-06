# Imagem de produção do Truco Paulista (usada pelo Dokploy e pelo Coolify).
# A mesma imagem corre o site, a fila dos bots e o Reverb; muda só o comando
# (ver docker-compose.dokploy.yml ou docker-compose.prod.yml).

# ---------------------------------------------------------------------------
# 1) Frontend: compila Vue + Tailwind. As variáveis VITE_* ficam gravadas no
#    JavaScript, por isso têm de chegar aqui como argumentos de build.
# ---------------------------------------------------------------------------
FROM node:22-alpine AS assets
WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY vite.config.js ./
COPY resources ./resources

ARG VITE_APP_NAME="Truco Paulista"
ARG VITE_REVERB_APP_KEY
ARG VITE_REVERB_HOST
ARG VITE_REVERB_PORT=443
ARG VITE_REVERB_SCHEME=https
ENV VITE_APP_NAME=$VITE_APP_NAME \
    VITE_REVERB_APP_KEY=$VITE_REVERB_APP_KEY \
    VITE_REVERB_HOST=$VITE_REVERB_HOST \
    VITE_REVERB_PORT=$VITE_REVERB_PORT \
    VITE_REVERB_SCHEME=$VITE_REVERB_SCHEME

RUN npm run build

# ---------------------------------------------------------------------------
# 2) PHP 8.3 com Nginx + PHP-FPM (serversideup/php: já traz pdo_mysql, redis
#    e pcntl, corre sem root e escuta na porta 8080).
# ---------------------------------------------------------------------------
FROM serversideup/php:8.3-fpm-nginx-alpine AS app

ENV PHP_OPCACHE_ENABLE=1 \
    HEALTHCHECK_PATH=/up \
    # No arranque do site: migrações e caches do Laravel (config, rotas, vistas).
    AUTORUN_ENABLED=true \
    AUTORUN_LARAVEL_STORAGE_LINK=false

WORKDIR /var/www/html

# GMP: contas das chaves das notificações push (Web Push) muito mais rápidas.
USER root
RUN install-php-extensions gmp
USER www-data

# Dependências PHP primeiro (fica em cache enquanto o composer.lock não muda).
COPY --chown=www-data:www-data composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY --chown=www-data:www-data . .
COPY --from=assets --chown=www-data:www-data /app/public/build ./public/build

RUN composer dump-autoload --optimize --no-dev \
    && rm -rf tests node_modules .env

USER www-data
