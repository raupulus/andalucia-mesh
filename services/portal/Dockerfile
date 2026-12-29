# ==============================================================================
# Dockerfile (services/portal)
#
# Imagen de producción para el Portal Web Laravel y Daemon de Tareas.
# Basada en serversideup/php:8.5-fpm-nginx con compilación de assets en Node.js.
# ==============================================================================

# --- Etapa 1: Compilación de Assets de Frontend ---
FROM node:22-alpine AS assets

WORKDIR /app

COPY package.json package-lock.json ./
RUN npm ci --ignore-scripts

COPY vite.config.js build-configurador.js build-mesh-admin.js ./
COPY resources resources

RUN npm run build

# --- Etapa 2: Imagen Final PHP-FPM + Nginx ---
FROM serversideup/php:8.5-fpm-nginx AS final

USER root

# Aplicar últimos parches de seguridad de Debian 13 sobre la imagen base
RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y \
    && rm -rf /var/lib/apt/lists/*

# Instalar extensiones intl y gd (requerida por Dompdf para procesar imágenes PNG)
RUN install-php-extensions intl gd

# Mitigación CVE-2026-109618 y CVE-2026-109619 (PHP2Shell - RCE en multipart/form-data)
# IMPORTANTE: Si en el futuro necesitas subir archivos/imágenes desde /admin y PHP >= 8.5.13,
# cambia Off por On aquí, en /srv/portal/.env (PHP_FILE_UPLOADS) y en Nginx (snm-ratelimit.conf).
RUN printf "; Mitigacion CVE-2026-109618 / CVE-2026-109619 (PHP2Shell)\nfile_uploads = Off\nsession.upload_progress.enabled = Off\n" \
    > /usr/local/etc/php/conf.d/zzzz-cve-2026-109618-mitigation.ini

# Optimización y variables del entorno de ejecución
ENV AUTORUN_ENABLED=true \
    SSL_MODE=off \
    PHP_OPCACHE_ENABLE=1 \
    NGINX_HTTP_PORT=8080

WORKDIR /var/www/html

# Copiar dependencias de Composer
COPY --chown=www-data:www-data composer.json composer.lock ./

USER www-data

# Instalar dependencias PHP de producción sin ejecutar scripts aún
RUN composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --no-scripts

# Copiar código fuente
COPY --chown=www-data:www-data . .

# Copiar assets compilados desde la etapa de frontend
COPY --from=assets --chown=www-data:www-data /app/public/build public/build

# Optimizar autoloader final de Composer
RUN composer dump-autoload --optimize --no-dev

# Publicar assets de Filament (CSS, JS, fuentes) para que siempre existan en la imagen
RUN php artisan filament:assets

# Estructura de directorios storage, caché compartida del mapa y permisos
USER root
RUN mkdir -p storage/framework/cache/data \
             storage/framework/sessions \
             storage/framework/views \
             storage/logs \
             bootstrap/cache \
             public/cache/mapa \
    && chown -R www-data:www-data storage bootstrap/cache public/cache \
    && chmod -R 775 storage bootstrap/cache public/cache

USER www-data

EXPOSE 8080
