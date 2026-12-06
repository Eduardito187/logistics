# syntax=docker/dockerfile:1.7

# ============================================================
# Base stage — dependencias comunes entre dev y prod
# ============================================================
# Derivado del Dockerfile de dis-commerce. Diferencia principal: PostgreSQL (pdo_pgsql)
# en vez de MariaDB, porque la plataforma logística usa PostGIS (ver ADR 003).
FROM php:8.4-fpm-alpine AS base

# Argumentos build-time para user/group (evitar problemas de permisos con bind mounts)
ARG UID=1000
ARG GID=1000

# Dependencias del sistema + extensiones PHP.
# sodium viene compilada en la imagen oficial: la usa la firma Ed25519 de etiquetas (ADR 004).
RUN apk add --no-cache \
        bash \
        curl \
        git \
        icu-dev \
        libzip-dev \
        libpq-dev \
        linux-headers \
        oniguruma-dev \
        freetype-dev \
        libjpeg-turbo-dev \
        libpng-dev \
        shadow \
        tzdata \
        $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pcntl \
        pdo_pgsql \
        pgsql \
        zip \
    && for i in 1 2 3 4 5; do \
         pecl install redis && break; \
         echo "pecl install redis failed (attempt $i/5), retrying in 10s..."; \
         sleep 10; \
       done \
    && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS \
    && rm -rf /var/cache/apk/* /tmp/*

# Git: confiar en el repo montado en /var/www/html para TODO usuario (uid del bind-mount ≠ usuario del
# contenedor → "fatal: detected dubious ownership"). A nivel --system (/etc/gitconfig) cubre cualquier
# invocación, incluso `docker compose run --entrypoint composer` que saltea el entrypoint. Idempotente.
RUN git config --system --add safe.directory /var/www/html

# Timezone Bolivia
ENV TZ=America/La_Paz
RUN cp /usr/share/zoneinfo/${TZ} /etc/localtime && echo "${TZ}" > /etc/timezone

# Drenado graceful de PHP-FPM (M-9 auditoría). Docker manda SIGTERM al parar el
# contenedor y PHP-FPM lo interpreta como apagado INMEDIATO (corta requests en
# vuelo). SIGQUIT es el apagado GRACEFUL de FPM: deja terminar los requests activos
# antes de salir. Se define en el stage base para que lo hereden dev y prod.
STOPSIGNAL SIGQUIT

# Composer desde imagen oficial
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Usuario `logistics` con UID/GID del host (Alpine trae grupos como 'ping' en GID 999)
RUN set -eux; \
    existing_group=$(getent group ${GID} | cut -d: -f1 || true); \
    if [ -n "$existing_group" ] && [ "$existing_group" != "root" ]; then \
        delgroup "$existing_group" 2>/dev/null || true; \
    fi; \
    existing_user=$(getent passwd ${UID} | cut -d: -f1 || true); \
    if [ -n "$existing_user" ] && [ "$existing_user" != "root" ]; then \
        deluser "$existing_user" 2>/dev/null || true; \
    fi; \
    addgroup -g ${GID} logistics; \
    adduser -u ${UID} -G logistics -h /home/logistics -s /bin/bash -D logistics; \
    # vendor/ y node_modules/ se crean acá con dueño logistics: los volúmenes named del compose
    # heredan el dueño del directorio de la imagen la primera vez (si no, quedan como root).
    mkdir -p /var/www/html/vendor /var/www/html/node_modules /home/logistics/.composer/cache; \
    chown -R ${UID}:${GID} /var/www/html /home/logistics

WORKDIR /var/www/html

# ============================================================
# Dev stage — Xdebug, pcov, herramientas de desarrollo
# ============================================================
FROM base AS dev

RUN apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install xdebug pcov \
    && docker-php-ext-enable xdebug pcov \
    && apk del .build-deps \
    && rm -rf /var/cache/apk/* /tmp/*

RUN apk add --no-cache \
        make \
        vim \
        htop \
        postgresql-client \
        redis

COPY .docker/php/php.dev.ini /usr/local/etc/php/conf.d/zzz-logistics.ini
# www.conf queda propiedad de root: el usuario de la app NO puede modificarlo
# (recurso copiado inmutable). El tuning por entorno (FPM_*) NO reescribe este
# archivo; el entrypoint genera un include SEPARADO y escribible
# (zzz-fpm-tuning.conf) que php-fpm FUSIONA sobre el pool [www] en el arranque.
COPY .docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY .docker/php/www.conf.template /usr/local/etc/php-fpm.d/www.conf.template
COPY --chmod=0755 .docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh

# Drop-in del pool, escribible SOLO por el usuario de la app (NO es un recurso
# copiado: es un archivo vacío generado en build). El entrypoint lo rellena con
# los valores FPM_*; vacío por defecto, rige www.conf. php-fpm carga *.conf en
# orden alfabético, así que `zzz-` se aplica al final y sus directivas ganan.
RUN install -o logistics -g logistics -m 0644 /dev/null /usr/local/etc/php-fpm.d/zzz-fpm-tuning.conf

USER logistics

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]

# ============================================================
# Vendor stage — (nota: el HEALTHCHECK va solo en el stage prod, más abajo) — instala las dependencias PHP para alimentar el build del tema
# ============================================================
# El tema Filament (resources/css/filament/admin/theme.css) hace `@import` de
# `vendor/filament/...` y app.css escanea `vendor/laravel/...` con `@source`. Como
# `vendor/` está en .dockerignore, el stage `assets` (solo Node) no lo tendría y
# `vite build` fallaría al resolver ese `@import`. Este stage produce `vendor/` y se
# copia al stage `assets`. (Reemplaza el hack de copiar vendor/filament a mano, V-19.)
FROM base AS vendor

ARG UID=1000
ARG GID=1000

USER logistics

# Se copia TODO el contexto porque composer.json usa repositorios de tipo `path`
# (packages/logistics/*): sin esas carpetas, `composer install` falla al resolverlos.
COPY --chown=${UID}:${GID} . /var/www/html

# Cache mount de Composer: reusa los tarballs descargados entre builds (se persiste con
# `cache-to: gha,mode=max` del job `image`). En el camino feliz NO se limpia la caché: vive en el mount,
# no en la capa de la imagen, así que no la infla y borrarla desperdiciaría la reutilización.
# AUTO-SANACIÓN: la caché persistida puede corromperse (p. ej. un archivo donde composer espera un
# directorio → "exists and is not a directory"). Si el install falla, se limpia la caché y se reintenta:
# solo paga el costo cuando ya está rota, sin perder el cacheo en los builds normales.
RUN --mount=type=cache,target=/home/logistics/.composer/cache,uid=1000,gid=1000 \
    composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts \
      || { echo "composer install falló; limpio la caché posiblemente corrupta y reintento…"; \
           composer clear-cache; \
           composer install --no-dev --no-interaction --prefer-dist --no-progress --no-scripts; }

# ============================================================
# Assets stage — compila el tema Filament y los assets con Vite
# ============================================================
# `public/build/` está en .gitignore, así que los assets NO vienen en el repo:
# se compilan acá y se copian a la imagen prod. Node solo vive en este stage, no
# en la imagen final. Para el tema custom de Filament ver resources/css/filament.
FROM node:22-alpine AS assets

WORKDIR /app

# Capa de dependencias cacheable: solo se reinstala si cambian los manifiestos.
COPY package.json package-lock.json ./
# Cache mount de npm: reusa los paquetes descargados entre builds (persistido por gha cache mode=max).
# --ignore-scripts: NO ejecuta lifecycle scripts de las dependencias en la instalación (defensa de
# cadena de suministro; SonarCloud lo exige). Es seguro acá: esbuild (vía Vite) trae su binario por
# plataforma como dependencia OPCIONAL (@esbuild/*), no por postinstall, así que `npm run build` funciona.
RUN --mount=type=cache,target=/root/.npm npm ci --ignore-scripts

# Fuente necesaria para `vite build` (resources/, vite.config.js, etc.).
COPY . .

# `vendor/` (filament + laravel) debe existir para que `vite build` resuelva el `@import`
# del tema y los `@source` de Tailwind. Viene del stage `vendor` porque `.dockerignore`
# lo excluye del contexto.
COPY --from=vendor /var/www/html/vendor ./vendor

RUN npm run build

# ============================================================
# Prod stage — código copiado, optimizado
# ============================================================
# Sin Xdebug/pcov ni herramientas de dev (make/vim/htop/redis-cli): esas solo
# viven en el stage `dev`. Acá se suma supervisor para correr los workers de cola
# y el scheduler bajo un solo proceso con reinicio automático (ver docs/deploy.md).
FROM base AS prod

# Los ARG son por-stage: hay que redeclararlos para que `${UID}`/`${GID}` resuelvan
# en los COPY --chown y chown de este stage (si no, quedarían vacíos).
ARG UID=1000
ARG GID=1000

# supervisor gobierna los workers de cola y el scheduler en el contenedor de workers.
# postgresql-client (pg_dump/pg_restore/psql): lo necesitan `db:backup`, `backup:create`,
# `backup:verify` y `backup:restore`; sin él esos comandos fallan en staging/producción.
# Es el MISMO paquete que el stage `dev` (hoy major 18), así un dump hecho en prod se
# restaura con las mismas herramientas que en dev. Debe ser major >= al servidor
# (PostgreSQL 17): pg_dump no puede volcar un servidor más nuevo que él mismo.
RUN apk add --no-cache supervisor postgresql-client \
    && mkdir -p /var/log/supervisor \
    && chown -R ${UID}:${GID} /var/log/supervisor

COPY .docker/php/php.prod.ini /usr/local/etc/php/conf.d/zzz-logistics.ini
# www.conf queda propiedad de root: el usuario de la app NO puede modificarlo
# (recurso copiado inmutable). El tuning por entorno (FPM_*) NO reescribe este
# archivo; el entrypoint genera un include SEPARADO y escribible
# (zzz-fpm-tuning.conf) que php-fpm FUSIONA sobre el pool [www] en el arranque.
COPY .docker/php/www.conf /usr/local/etc/php-fpm.d/www.conf
COPY .docker/php/www.conf.template /usr/local/etc/php-fpm.d/www.conf.template
COPY --chmod=0755 .docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY .docker/supervisor/supervisord.conf /etc/supervisor/supervisord.conf

# Drop-in del pool, escribible SOLO por el usuario de la app (NO es un recurso
# copiado: es un archivo vacío generado en build). El entrypoint lo rellena con
# los valores FPM_*; vacío por defecto, rige www.conf. php-fpm carga *.conf en
# orden alfabético, así que `zzz-` se aplica al final y sus directivas ganan.
RUN install -o logistics -g logistics -m 0644 /dev/null /usr/local/etc/php-fpm.d/zzz-fpm-tuning.conf

COPY --chown=${UID}:${GID} . /var/www/html

USER logistics

# Dependencias de producción, autoloader autoritativo (sin escaneo de FS en runtime).
# Mismo auto-sanado que el stage `vendor`: si una caché corrupta tumba el install, se limpia y reintenta.
RUN --mount=type=cache,target=/home/logistics/.composer/cache,uid=1000,gid=1000 \
    composer install --no-dev --no-interaction --prefer-dist --no-progress \
        --optimize-autoloader --classmap-authoritative --no-scripts \
      || { echo "composer install falló; limpio la caché posiblemente corrupta y reintento…"; \
           composer clear-cache; \
           composer install --no-dev --no-interaction --prefer-dist --no-progress \
               --optimize-autoloader --classmap-authoritative --no-scripts; }

# Assets compilados por Vite (tema Filament + app) desde el stage `assets`, y los
# assets propios de Filament/Livewire publicados a public/ (vendor/filament, etc.).
# Ambos son derivados del código, no del env, así que es seguro hornearlos en build.
COPY --chown=${UID}:${GID} --from=assets /app/public/build /var/www/html/public/build
RUN php artisan filament:assets

# Páginas de error estáticas del servidor web, horneadas desde las vistas `errors.*` de ESTE commit (el
# stage `web` las copia de acá): nginx nunca muestra su página cruda ni una versión vieja de las nuestras.
RUN php artisan logistics:error-pages:build

# OJO: el `config:cache` NO se hace acá. En build el env de producción todavía no
# existe y quedaría cacheado con los defaults, un bug clásico de contenedores. Las
# caches de arranque las genera el entrypoint cuando OPTIMIZE_ON_BOOT=true, ya con
# el env real inyectado (ver entrypoint.sh y docs/deploy.md).

EXPOSE 9000

# HEALTHCHECK del rol WEB (M-9 auditoría): confirma que PHP-FPM está aceptando en
# :9000 (busybox `nc -z`). Es la señal de liveness del contenedor FPM.
#
# OJO: esta imagen también corre los WORKERS (supervisor, SIN FPM en :9000). Esos
# contenedores DEBEN sobreescribir este healthcheck (el docker-compose.yml ya lo
# hace con `pgrep -f queue:work`/`schedule:work`), o lo reportarán como unhealthy.
#
# READINESS a nivel de orquestador: enrutar tráfico solo cuando `/api/v1/health`
# (vía nginx → FPM) responda 200; `/up` sirve de liveness ligero. El readiness de
# aplicación (DB/Redis arriba) NO se puede medir desde dentro del contenedor FPM.
HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD nc -z 127.0.0.1 9000 || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm", "-F"]

# ============================================================
# Web stage — Nginx con el `public/` horneado (staging / despliegues sin bind-mount)
# ============================================================
# En dev nginx monta el código del host. En un despliegue inmutable (staging) no hay código en el
# host: nginx necesita los estáticos (build de Vite, assets de Filament/Livewire publicados, Leaflet
# self-host, index.php para el try_files) DENTRO de su imagen. Se copian del stage `prod`, así web y
# app salen SIEMPRE del mismo commit. Los .php se ejecutan en el contenedor `app` (fastcgi app:9000).
#
# SEGURIDAD (Sonar docker:S6471): imagen oficial NO-ROOT de nginx (corre como uid 101). Un usuario sin
# privilegios no puede abrir el puerto 80, así que adentro escucha en 8080; el compose de staging publica
# STAGING_HTTP_PORT → 8080 (hacia afuera no cambia nada). El default.conf de dev (80) se reescribe acá.
FROM nginxinc/nginx-unprivileged:1.27-alpine AS web

# Lo copiado queda de ROOT y solo legible por nginx (Sonar: "make sure the copied resource cannot be
# modified by a non-root user"): el proceso uid 101 lee la config y los estáticos pero no puede alterarlos.
# Los ajustes se hacen como root y recién al final se baja a uid 101.
USER root

COPY .docker/nginx/default.conf /etc/nginx/conf.d/default.conf
# Páginas de error propias: nginx nunca muestra su página cruda (ver snippets/error-pages.conf).
COPY .docker/nginx/snippets/error-pages.conf /etc/nginx/snippets/error-pages.conf
# Cabecera `Server` propia (filtro njs; el módulo se carga en el CMD de abajo).
COPY .docker/nginx/snippets/server-header.conf /etc/nginx/snippets/server-header.conf
COPY .docker/nginx/njs /etc/nginx/njs
COPY --from=prod /var/www/html/.docker/nginx/errors /etc/nginx/errors
COPY --from=prod /var/www/html/public /var/www/html/public

# Puerto no privilegiado + `/storage/...` público (archivos subidos al disco `public`): el volumen de
# storage de la app se monta en /var/www/html/storage (solo lectura) y este symlink lo expone, igual que
# `storage:link`. Permisos: root dueño, resto solo lectura (dirs 755, archivos 644).
RUN sed -i -e 's/listen 80 default_server;/listen 8080 default_server;/' \
           -e 's/listen \[::\]:80 default_server;/listen [::]:8080 default_server;/' \
           /etc/nginx/conf.d/default.conf \
    && grep -q 'listen 8080 default_server;' /etc/nginx/conf.d/default.conf \
    && chown root:root /etc/nginx/conf.d/default.conf && chmod 644 /etc/nginx/conf.d/default.conf \
    && chown -R root:root /var/www/html/public /etc/nginx/snippets /etc/nginx/errors /etc/nginx/njs \
    && chmod 755 /etc/nginx/snippets /etc/nginx/errors /etc/nginx/njs \
    && chmod 644 /etc/nginx/snippets/*.conf /etc/nginx/errors/* /etc/nginx/njs/* \
    && find /var/www/html/public -type d -exec chmod 755 {} + \
    && find /var/www/html/public -type f -exec chmod 644 {} + \
    && ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage

USER 101

EXPOSE 8080

# Arranca con el módulo njs cargado (reemplaza la cabecera `Server`; ver snippets/server-header.conf).
CMD ["nginx", "-g", "load_module modules/ngx_http_js_module.so; daemon off;"]

# Liveness de punta a punta: nginx → FPM → Laravel (`/up`). Si FPM no responde, el web queda unhealthy.
HEALTHCHECK --interval=15s --timeout=5s --start-period=20s --retries=5 \
    CMD wget -q -O /dev/null http://127.0.0.1:8080/up || exit 1
