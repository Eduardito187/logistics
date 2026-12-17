#!/usr/bin/env bash
# ============================================================
# Entrypoint del contenedor app — logistics
# ============================================================
# Misma lógica que el entrypoint de dis-commerce (incluidas sus lecciones de incidentes),
# adaptada a PostgreSQL.
set -e

# ------------------------------------------------------------
# 0. Git: confiar en el repo montado (evita "dubious ownership")
# ------------------------------------------------------------
# El working dir es un bind mount cuyo dueño (uid del host) no coincide con el usuario del contenedor, así que
# git se niega a operar ("fatal: detected dubious ownership in repository at '/var/www/html'") y ensucia la
# salida de composer (que usa git para detectar versiones). Marcar el directorio como seguro lo silencia. Es
# idempotente y no falla el arranque si git no está. (Ver docs: git safe.directory para repos montados.)
git config --global --add safe.directory /var/www/html > /dev/null 2>&1 || true

# ------------------------------------------------------------
# 1. Esperar a PostgreSQL
# ------------------------------------------------------------
# DB_WAIT_TIMEOUT (segundos): tope de espera. 0 = esperar indefinidamente (default, comportamiento de dev).
# En despliegues (staging) se fija un tope para que una credencial mala FALLE claro en vez de colgar el
# deploy hasta el timeout del job.
# El tope se mide en TIEMPO REAL ($SECONDS), no en intentos: con credenciales malas PgBouncer puede dejar
# un intento colgado mucho tiempo (espera su propia auth contra Postgres), y contar intentos convertía
# "180" en horas. Además cada intento se corta a 10 s con `timeout`.
if [ -n "$DB_HOST" ]; then
    echo "[entrypoint] Esperando PostgreSQL en ${DB_HOST}:${DB_PORT:-5432}..."
    wait_start=$SECONDS
    until timeout 10 php -r "try { new PDO('pgsql:host=${DB_HOST};port=${DB_PORT:-5432};dbname=${DB_DATABASE:-logistics}', '${DB_USERNAME:-logistics}', '${DB_PASSWORD:-logistics}'); exit(0); } catch (\Throwable \$e) { exit(1); }" > /dev/null 2>&1; do
        if [[ "${DB_WAIT_TIMEOUT:-0}" -gt 0 && $((SECONDS - wait_start)) -ge "${DB_WAIT_TIMEOUT}" ]]; then
            echo "[entrypoint] ERROR: PostgreSQL no aceptó la conexión en ${DB_WAIT_TIMEOUT}s (¿host caído o credenciales incorrectas?)." >&2
            exit 1
        fi
        sleep 1
    done
    echo "[entrypoint] PostgreSQL listo."
fi

# ------------------------------------------------------------
# 2. Directorios de storage (bind mount fresco)
# ------------------------------------------------------------
mkdir -p /var/www/html/storage/framework/{cache,sessions,views}
mkdir -p /var/www/html/storage/logs
mkdir -p /var/www/html/bootstrap/cache
# Disco `public` de Laravel: carpeta destino de la media subida (fotos de POD/daños/collages, etc.).
mkdir -p /var/www/html/storage/app/public

# ------------------------------------------------------------
# 2a-bis. Symlink public/storage -> storage/app/public (equivalente a `php artisan storage:link`)
# ------------------------------------------------------------
# El symlink se hornea en la imagen (Dockerfile), PERO en DEV el bind mount del código monta el
# `public/` del host ENCIMA y TAPA el symlink del build → sin esto, la media subida al disco `public`
# no se sirve por `/storage/...` (y nginx, que resuelve /storage al symlink, devolvería 404). Se
# (re)crea en cada arranque de forma idempotente con `ln -sfn` (más robusto que `storage:link` en un
# entrypoint: no necesita bootear la app ni falla si el enlace ya existe). En PROD (sin bind mount) es
# un no-op: el enlace ya apunta bien. Si el bind mount del host no admite symlinks, solo avisa.
if ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage 2>/dev/null; then
    echo "[entrypoint] Symlink public/storage -> storage/app/public listo (media del disco public servible)."
else
    echo "[entrypoint] AVISO: no se pudo crear public/storage (¿el bind mount del host no admite symlinks?)." >&2
fi

# ------------------------------------------------------------
# 2a. Autoloader de Composer — sincronizar en DEV (COMPOSER_INSTALL_ON_BOOT=true)
# ------------------------------------------------------------
# El monolito modular suma paquetes (packages/<ctx>) con su propio prefijo PSR-4. Al
# agregar un paquete nuevo, su prefijo NO entra al autoloader del contenedor hasta volver
# a correr composer; mientras tanto, una ruta que referencia su controller tira
# "Invalid route action" (la clase no se puede autoload-ear y aborta el grupo entero).
# En DEV sincronizamos vendor con composer.lock en el arranque del contenedor WEB, para
# que los paquetes nuevos se carguen solos, sin comandos extra. Tolerante: si falla (p. ej.
# sin red para una dependencia no cacheada) solo avisa, no tumba el arranque.
# PROD NO activa esta var (su imagen hornea el autoloader autoritativo en build); queda false.
if [ "$1" = "php-fpm" ] && [ "${COMPOSER_INSTALL_ON_BOOT:-false}" = "true" ]; then
    # Solo correr composer si composer.lock CAMBIÓ desde el último install exitoso. El autoloader del
    # monolito solo necesita regenerarse cuando entran/salen paquetes o dependencias; en los arranques
    # donde el lock no cambió, `composer install` es un no-op CARO (resuelve y verifica todo el árbol) que
    # retrasa que php-fpm escuche y que el contenedor pase a healthy → frena TODO el stack (nginx, assets,
    # workers y scheduler esperan a `app: service_healthy`). Se compara el sha256 del lock contra un marcador
    # guardado en el volumen `vendor` (persistente): si coincide, se omite. Un lock nuevo (paquete agregado)
    # cambia el hash → corre composer y actualiza el marcador, conservando el turnkey del monolito modular.
    lock_hash="$(sha256sum /var/www/html/composer.lock 2>/dev/null | cut -d' ' -f1)"
    lock_marker="/var/www/html/vendor/.composer-lock-hash"
    if [ -n "$lock_hash" ] && [ "$(cat "$lock_marker" 2>/dev/null)" = "$lock_hash" ]; then
        echo "[entrypoint] composer.lock sin cambios → omito composer install (autoloader al día)."
    else
        echo "[entrypoint] COMPOSER_INSTALL_ON_BOOT=true → sincronizando dependencias/autoloader (dev)..."
        if composer install --no-interaction --no-scripts --no-progress; then
            [ -n "$lock_hash" ] && printf '%s' "$lock_hash" > "$lock_marker" 2>/dev/null || true
        else
            echo "[entrypoint] AVISO: no se pudo sincronizar composer (¿sin red o lock desfasado?)."
        fi
    fi
fi

# ------------------------------------------------------------
# 2b. PHP-FPM — tuning del pool parametrizable por entorno (FPM_*)
# ------------------------------------------------------------
# php-fpm NO interpola variables de entorno en directivas numéricas
# (`pm.max_children = $ENV{...}` falla), así que el tuning FPM_* se genera acá a
# partir de `www.conf.template` en un include SEPARADO y escribible
# (zzz-fpm-tuning.conf), que php-fpm FUSIONA sobre el pool [www] al cargar los
# *.conf en orden alfabético (`zzz-` se aplica al final y manda). El www.conf
# horneado es inmutable (propiedad de root) y queda como fallback: si el drop-in
# no es escribible, no se toca nada y rigen sus defaults. El arranque nunca
# depende de este paso.
FPM_POOL_TARGET="/usr/local/etc/php-fpm.d/zzz-fpm-tuning.conf"
FPM_POOL_TEMPLATE="/usr/local/etc/php-fpm.d/www.conf.template"
if [[ -f "$FPM_POOL_TEMPLATE" && -w "$FPM_POOL_TARGET" ]]; then
    echo "[entrypoint] Renderizando pool php-fpm (FPM_*)..."
    sed \
        -e "s/__FPM_PM__/${FPM_PM:-dynamic}/" \
        -e "s/__FPM_MAX_CHILDREN__/${FPM_MAX_CHILDREN:-50}/" \
        -e "s/__FPM_START_SERVERS__/${FPM_START_SERVERS:-8}/" \
        -e "s/__FPM_MIN_SPARE__/${FPM_MIN_SPARE:-8}/" \
        -e "s/__FPM_MAX_SPARE__/${FPM_MAX_SPARE:-16}/" \
        -e "s/__FPM_MAX_REQUESTS__/${FPM_MAX_REQUESTS:-1000}/" \
        "$FPM_POOL_TEMPLATE" > "$FPM_POOL_TARGET"
fi

# ------------------------------------------------------------
# 3. Caches de arranque — OPT-IN explícito (OPTIMIZE_ON_BOOT=true)
# ------------------------------------------------------------
# El `config:cache` NO se hornea en la imagen: ahí el env de producción todavía
# no está inyectado y quedaría cacheado con los defaults del build (bug clásico).
# En su lugar se cachea en el arranque del contenedor, cuando el env real ya está
# presente. Es local a cada contenedor (web y workers), así que correrlo en cada
# réplica es seguro e idempotente. Dev lo deja apagado (OPTIMIZE_ON_BOOT=false).
if [ "${OPTIMIZE_ON_BOOT:-false}" = "true" ]; then
    echo "[entrypoint] OPTIMIZE_ON_BOOT=true → cacheando config/route/view/event..."
    # Limpiar los caches LOCALES (archivos en bootstrap/cache) antes de regenerarlos: en un
    # `docker restart` el filesystem del contenedor persiste, así que `route:cache` sobre rutas
    # ya cacheadas carga una CompiledRouteCollection (no una RouteCollection fresca) y revienta
    # con TypeError en RouteCacheCommand::buildRouteCacheFile(). NO usar `optimize:clear` aquí:
    # ese también hace `cache:clear` y vaciaría el Valkey COMPARTIDO en cada arranque de cada
    # réplica. Estos `*:clear` solo tocan archivos locales y son idempotentes.
    php artisan route:clear
    php artisan config:clear
    php artisan view:clear
    php artisan event:clear
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
    # Filament v4: cachea el descubrimiento de recursos/páginas/componentes y los
    # iconos Blade (menos reflexión y escaneo de FS por request en el admin).
    php artisan filament:optimize
fi

# ------------------------------------------------------------
# 4. Migraciones — OPT-IN explícito (AUTO_MIGRATE=true) — SÍ BLOQUEA
# ------------------------------------------------------------
# Apagado por defecto: con varias réplicas web todas correrían `migrate` a la vez.
# En cloud la migración va en un job de deploy único.
# Es lo ÚNICO (además de composer si cambió el lock) que corre SÍNCRONO antes de php-fpm: el esquema debe
# estar listo antes de servir el primer request. En arranques calientes `migrate` solo revisa la tabla de
# migraciones (no hay pendientes) y es rápido; el primer boot sí tarda (crea el esquema), y eso es correcto.
if [ -n "$DB_HOST" ] && [ "$1" = "php-fpm" ] && [ "${AUTO_MIGRATE:-false}" = "true" ]; then
    echo "[entrypoint] AUTO_MIGRATE=true → corriendo migraciones..."
    php artisan migrate --force
fi

# ------------------------------------------------------------
# 4b/5/5b. PREP IDEMPOTENTE — EN SEGUNDO PLANO (no bloquea que php-fpm escuche)
# ------------------------------------------------------------
# Antes, todo esto (páginas de error, 9 backfills/reconciliaciones, recarga de workers y limpieza de locks)
# corría EN SERIE y SÍNCRONO antes de `exec php-fpm`. Como el healthcheck de `app` solo pasa cuando php-fpm
# escucha en :9000, el contenedor tardaba minutos en ponerse healthy y TODO el stack esperaba en cascada
# (nginx/assets/workers/scheduler/telemetry dependen de `app: service_healthy`) → el síntoma de "no termina
# de levantar". Ninguna de estas tareas necesita bloquear el arranque: son idempotentes y eventualmente
# consistentes. Se lanzan en un subshell EN SEGUNDO PLANO; el entrypoint sigue derecho a `exec php-fpm`, que
# escucha en segundos y pone `app` healthy ya, destrabando el resto del stack. El subshell sobrevive al
# `exec` (sus procesos siguen como hijos de php-fpm, PID 1, que los reapea). Tolerante: cada paso traga su
# error con `|| echo AVISO` y nunca tumba nada.
SERVICE_ROLE="${APP_SERVICE_ROLE:-monolith}"
if [ "$1" = "php-fpm" ]; then
    (
        # Dentro del subshell no queremos que un fallo aborte los pasos siguientes (cada uno es tolerante).
        set +e

        # Páginas de error del servidor web (vistas `errors.*` → estáticos que sirve nginx). No toca la base.
        # SIEMPRE salvo en el rol telemetry. Si falla, quedan los archivos anteriores.
        if [ "$SERVICE_ROLE" != "telemetry" ]; then
            php artisan logistics:error-pages:build \
                || echo "[entrypoint:bg] AVISO: no se pudieron regenerar las páginas de error; quedan las anteriores." >&2
        fi

        # Reconciliaciones de datos (OPT-IN AUTO_BACKFILL_ORDERS). "Pedidos" (commerce Orders) debe reflejar
        # los envíos que entraron por ingesta/seeders sin checkout; el resto pone al día tracking, ciudad,
        # alcance, fechas, tripulaciones y paradas de ruta. Todas idempotentes (saltan lo ya hecho).
        if [ -n "$DB_HOST" ] && [ "${AUTO_BACKFILL_ORDERS:-false}" = "true" ]; then
            echo "[entrypoint:bg] AUTO_BACKFILL_ORDERS=true → reconciliando Pedidos desde envíos (segundo plano)..."
            php artisan commerce:orders:backfill-from-shipments --force --no-interaction \
                || echo "[entrypoint:bg] AVISO: el backfill de Pedidos falló; se reintenta en el próximo arranque."
            echo "[entrypoint:bg] → reproyectando tracking desde las entregas de execution..."
            php artisan logistics:tracking:reconcile-from-execution --force \
                || echo "[entrypoint:bg] AVISO: el reconcile de tracking falló."
            php artisan logistics:shipments:backfill-city --force \
                || echo "[entrypoint:bg] AVISO: el relleno de ciudad de envíos falló."
            php artisan logistics:shipments:backfill-scope --force \
                || echo "[entrypoint:bg] AVISO: el relleno de origen y departamento de envíos falló."
            php artisan logistics:staff:backfill-city --force \
                || echo "[entrypoint:bg] AVISO: el relleno de ciudad del personal falló."
            php artisan logistics:tracking:reconcile-dates --force \
                || echo "[entrypoint:bg] AVISO: la puesta al día de fechas del seguimiento falló."
            php artisan logistics:fleet:reconcile-crews --force \
                || echo "[entrypoint:bg] AVISO: el saneo de tripulaciones falló."
            php artisan logistics:execution:reconcile-route-stops --force \
                || echo "[entrypoint:bg] AVISO: el saneo de paradas de ruta falló."
        fi

        # Recarga de workers + limpieza de locks del scheduler — SOLO la unidad principal (monolith). Una
        # réplica de un rol acotado (telemetry) que arranca/escala NO debe reiniciar los workers ni limpiar
        # los mutex del scheduler de toda la plataforma.
        if [ "$SERVICE_ROLE" = "monolith" ]; then
            # `queue:work` mantiene el framework en memoria: sin esta señal un worker sigue ejecutando el
            # código anterior al deploy (incidente real en dis-commerce, 2026-07-19).
            for attempt in 1 2 3; do
                if php artisan queue:restart > /dev/null 2>&1; then
                    echo "[entrypoint:bg] Workers señalizados."
                    break
                fi
                if [ "$attempt" = "3" ]; then
                    echo "[entrypoint:bg] AVISO: no se pudo señalizar la recarga (¿Valkey no disponible?)."
                else
                    sleep 2
                fi
            done
            # `withoutOverlapping()` deja un mutex en Valkey; si una tarea se mató a mitad (deploy/OOM), el
            # mutex no se libera y el scheduler SALTA esa tarea hasta que expire (el pump del outbox quedó
            # congelado horas en un incidente real). `schedule:clear-cache` (NO `clear-mutex`, que no existe)
            # borra esos mutex al arrancar.
            php artisan schedule:clear-cache > /dev/null 2>&1 \
                || echo "[entrypoint:bg] AVISO: no se pudo limpiar los mutex del scheduler (¿Valkey no disponible?)."
        fi

        echo "[entrypoint:bg] Prep idempotente en segundo plano completado."
    ) &
    echo "[entrypoint] Prep idempotente (páginas de error, backfills, recarga de workers, locks) corriendo en SEGUNDO PLANO; php-fpm arranca ya."
fi

# ------------------------------------------------------------
# 6. Comando original
# ------------------------------------------------------------
# OPcache preload: SOLO para php-fpm y opt-in (OPCACHE_PRELOAD=true). Va por `-d` y no en el ini porque
# el ini lo leen también los procesos CLI (artisan/scheduler/workers), donde recompilar el classmap en
# cada arranque es puro costo y un archivo que no compila mata el proceso (rompió el build de la imagen).
# Apagado por defecto hasta validarlo con load test; si php-fpm no arranca con preload, basta quitar la env.
if [ "$1" = "php-fpm" ] && [ "${OPCACHE_PRELOAD:-false}" = "true" ] && [ -f /var/www/html/bootstrap/preload.php ]; then
    echo "[entrypoint] OPCACHE_PRELOAD=true → php-fpm con preload (bootstrap/preload.php)."
    shift
    exec php-fpm -d opcache.preload=/var/www/html/bootstrap/preload.php "$@"
fi

exec "$@"
