# Checklist de hardening de producción — logistics (Dismac)

Checklist **verificable** para pasar la plataforma a producción. Cada ítem trae **cómo comprobarlo**
(comando o archivo). Los comandos `artisan` se corren dentro del contenedor:
`docker compose exec -T app php artisan <comando>`.

Regla base: **todo secreto vive en el `.env` del servidor o en el gestor de secretos, NUNCA en el repo.**
El `.env.example` trae valores de desarrollo (p. ej. `DB_PASSWORD=logistics`): son plantillas, no
credenciales de producción.

> Convención: ☐ pendiente · ✅ verificado. Marcar solo tras correr la comprobación.

---

## 1. Aplicación (APP_*)

- ☐ **`APP_ENV=production`**
  Verificar: `php artisan about | grep -i environment`. Debe decir `production`.
- ☐ **`APP_DEBUG=false`** (el `.env.example` trae `true`)
  Por qué: con `true` se filtran stack traces, variables de entorno y rutas internas en cualquier error.
  Verificar: `php artisan about | grep -i debug` → `false`. O pegar una URL inexistente del admin y
  confirmar que NO aparece el trace de Ignition/Whoops.
- ☐ **`APP_KEY` único y rotado por entorno** (el `.env.example` lo trae vacío)
  Por qué: cifra cookies/sesiones y deriva el token de `/api/metrics`. Nunca reutilizar el de otro
  entorno ni el de un repo de ejemplo. Generar: `php artisan key:generate --force` (una vez, y guardarlo
  en el gestor de secretos). Verificar: `php artisan about | grep -i "application key"` no vacío.
- ☐ **`APP_URL` con el dominio HTTPS real** (`https://...`, no `http://localhost:8110`).
  Verificar: `grep '^APP_URL=' .env`.
- ☐ **Config/ruta/evento cacheados** (rendimiento + detecta errores de config en el deploy):
  `php artisan config:cache && php artisan route:cache && php artisan event:cache`.
  Verificar: existen `bootstrap/cache/config.php` y `bootstrap/cache/routes-v7.php`.
  Nota: cachear config hace que `env()` fuera de `config/*` devuelva null — usar siempre `config()`.

## 2. HTTPS, cookies y sesión

- ☐ **HTTPS forzado en el borde** (nginx/terminación TLS) y `APP_URL` en `https`.
  Verificar: `curl -sI http://<dominio>/` redirige (301/308) a `https://`.
- ☐ **HSTS presente sobre HTTPS** — lo emite `app/Http/Middleware/SecurityHeaders.php` solo cuando
  `request->isSecure()`. Verificar: `curl -sI https://<dominio>/admin | grep -i strict-transport-security`.
  Si falta, el proxy no está pasando `X-Forwarded-Proto=https` → revisar `TrustProxies`/`bootstrap/app.php`.
- ☐ **Cookies seguras**: `SESSION_SECURE_COOKIE=true` (solo viajan sobre HTTPS) y revisar
  `SESSION_SAME_SITE` (default `lax`). Verificar: `curl -sI https://<dominio>/admin/login | grep -i set-cookie`
  debe incluir `Secure` y `HttpOnly`.
- ☐ **`SESSION_DRIVER=redis`** (ya es el default) y **`SESSION_DOMAIN`** fijado al dominio real.
  Multi-réplica: sesión en Valkey (no `file`), ya cubierto. Archivo: `config/session.php`, `.env`.
- ☐ **`SESSION_ENCRYPT`**: evaluar `true` si la sesión guarda datos sensibles.

## 3. Base de datos y PgBouncer

- ☐ **Credenciales de BD NO triviales** — el `.env.example` trae `DB_PASSWORD=logistics`. En producción:
  usuario y contraseña propios, largos y únicos. Verificar: `grep '^DB_PASSWORD=' .env` no es `logistics`.
- ☐ **PgBouncer (pooling a escala)**: si `DB_HOST=pgbouncer` / `DB_PORT=6432`, entonces
  **`DB_EMULATE_PREPARES=true`** es obligatorio.
  Por qué (memoria `pg-pgbouncer-gotchas`): en transaction pooling los prepared statements con estado de
  sesión lanzan `0A000 "cached plan must not change result type"` tras una migración viva y tumban los
  requests autenticados. Verificar: `grep -E '^DB_(HOST|PORT|EMULATE_PREPARES)=' .env`.
- ☐ **DDL/migraciones por la conexión DIRECTA** (no por PgBouncer): `DB_DIRECT_HOST`/`DB_DIRECT_PORT`
  apuntan al Postgres real; migrar con `--database=pgsql_direct`. Archivo: `config/database.php`, `.env`.
- ☐ **Tuning de Postgres acorde a la RAM real** (`PG_SHARED_BUFFERS`, `PG_EFFECTIVE_CACHE_SIZE`,
  `PG_WORK_MEM`, `PG_MAX_CONNECTIONS`). Archivo: bloque "Tuning de Postgres" del `.env`.

## 4. Caché, colas y tiempo real

- ☐ **`CACHE_STORE=redis`** y **`QUEUE_CONNECTION=redis`** (defaults). Verificar: `php artisan about`.
- ☐ **`REDIS_PASSWORD` fijado** (el `.env.example` trae `null`). En producción, contraseña en Valkey.
  Verificar: `grep '^REDIS_PASSWORD=' .env` no es `null`/vacío.
- ☐ **Workers de cola corriendo** (uno por cola: `default`, `outbox`, `notifications`, `planning`) y el
  **`scheduler`** (`schedule:work`). Verificar: `docker compose ps` muestra los servicios arriba;
  `php artisan queue:monitor` / `php artisan outbox:health` (ver §9).
- ☐ **Soketi (tiempo real) con credenciales propias**: `PUSHER_APP_KEY`/`PUSHER_APP_SECRET` NO los de
  ejemplo (`dismaclocalkey`/`dismaclocalsecret`). El secreto firma el acceso a canales privados.
  Verificar: `grep -E '^PUSHER_APP_(KEY|SECRET)=' .env`.

## 5. Headers de seguridad y CSP

- ☐ **Middleware `SecurityHeaders` activo** en el panel: emite `Content-Security-Policy`,
  `X-Frame-Options: SAMEORIGIN`, `X-Content-Type-Options: nosniff`, `Referrer-Policy` y HSTS sobre HTTPS.
  Archivo: `app/Http/Middleware/SecurityHeaders.php` (registrado en `AdminPanelProvider`).
  Verificar: `curl -sI https://<dominio>/admin | grep -iE 'content-security-policy|x-frame-options|x-content-type-options|referrer-policy'`.
- ☐ **Política CERO CDN**: la CSP sirve todo desde `'self'` (Leaflet/Geoman, fuentes Barlow, tiles
  self-host). Verificar que `MAP_TILE_URL` apunte a un tileserver propio con URL **pública** (no
  `localhost`, que en un servidor es la PC de quien mira). Archivo: `config/maps.php`, `.env`.
- ☐ **CORS restringido**: `CORS_ALLOWED_ORIGINS` con la lista real (NUNCA `*` en producción),
  `CORS_SUPPORTS_CREDENTIALS` solo si hace falta. Archivo: `config/cors.php`, `.env`.

## 6. Autenticación y acceso

- ☐ **2FA/MFA del admin** habilitado (Filament MFA TOTP) — memoria `auth-2fa-otp`.
- ☐ **`BCRYPT_ROUNDS=12`** (default) o mayor. Verificar: `grep '^BCRYPT_ROUNDS=' .env`.
- ☐ **`/api/metrics` protegido**: `METRICS_TOKEN` propio o derivado de `APP_KEY`, y
  `METRICS_IP_ALLOWLIST` con las IPs del scraper. Archivo: `.env`, `config/observability.php`.
- ☐ **Usuarios/seeders de prueba fuera de producción**: no cargar `TestDataSeeder` (`*@dismac.test` /
  `password123`). Verificar: ningún usuario con dominio `@dismac.test` en la base.

## 7. OPcache y PHP-FPM

- ☐ **OPcache activo en FPM** con `validate_timestamps=0` (no revalida en cada request).
  Por qué: rendimiento; el entrypoint activa el preload solo en php-fpm (`OPCACHE_PRELOAD`).
  Verificar: `php -i | grep -i opcache.enable` dentro del contenedor web, o `php artisan about`.
  Tras cada deploy: `php artisan opcache:clear` / reiniciar FPM para que tome el código nuevo
  (memoria `filament-admin-hardening`).
- ☐ **Pool FPM dimensionado** (`FPM_MAX_CHILDREN`, etc.) a la RAM del contenedor. Archivo: bloque
  "Tuning del pool PHP-FPM" del `.env`, `.docker/php/www.conf`.

## 8. Correo, errores y notificaciones

- ☐ **MAIL real** (no `log`): el default es `MAIL_MAILER=sendmail` (binario del host). Si el proveedor
  exige SMTP: `MAIL_MAILER=smtp` + `MAIL_HOST`/`MAIL_PORT`/credenciales. Confirmar `MAIL_FROM_ADDRESS`
  con el dominio real. Verificar: `grep -E '^MAIL_' .env`; enviar un correo de prueba.
- ☐ **Sentry configurado** (monitoreo de errores): `SENTRY_LARAVEL_DSN` con el DSN real,
  `SENTRY_ENVIRONMENT=production`, `SENTRY_SEND_DEFAULT_PII=false`, y muestreo de trazas conservador
  (`SENTRY_TRACES_SAMPLE_RATE=0.05` o menos). Requiere `composer require sentry/sentry-laravel`.
  Archivo: bloque Sentry del `.env`, `docs/observability.md`. Verificar: `php artisan about` lista Sentry,
  o forzar un error de prueba y verlo en el dashboard.
- ☐ **Logs a stderr/agregador**: en producción `LOG_STACK=json` (una línea JSON por evento),
  `LOG_LEVEL=info` o `warning` (no `debug`). Archivo: bloque LOG del `.env`.
- ☐ **Secretos de integraciones** fijados o inertes a propósito: `FCM_CREDENTIALS` (service-account.json
  FUERA del repo), `SAP_CONNECTOR_*`, `SHIPMENTS_MAGENTO_*`, `SMS_GATEWAY_*`, `TELEGRAM_BOT_TOKEN`,
  credenciales S3/MinIO (`AWS_*`, NO `minioadmin/minioadmin`). Verificar: `grep -E '^(AWS_ACCESS_KEY_ID|AWS_SECRET_ACCESS_KEY)=' .env` no es `minioadmin`.

## 9. Backups y salud del outbox

- ☐ **Backups automáticos + restore drill** programados y verdes. Ver `docs/ops/backups.md`.
  Verificar manualmente: `php artisan backup:run` (crea + verifica + poda) termina con código 0.
- ☐ **Salud del outbox** sin alarmas. Verificar: `php artisan outbox:health` (ver flags de umbral) sale
  con código 0. El outbox es el corazón del sistema (todo I/O externo pasa por él) y ya se congeló una
  vez por un mutex del scheduler — monitorear el lag es crítico.
- ☐ **Lag de replicación** (si hay standby): `php artisan logistics:replication:lag --exit-on-lag`.

## 10. Repositorio y secretos

- ☐ **`.env` NO versionado** (`git check-ignore .env` responde `.env`). Nunca commitear `.env`,
  `service-account.json`, llaves ni dumps.
- ☐ **`composer audit` limpio** (o advisories justificadas) — ver `.claude/skills/ci-quality-gates`.
- ☐ **`APP_DEBUG`/claves de ejemplo revisadas** una última vez con `php artisan about` antes de abrir
  tráfico.

---

### Verificación rápida de un vistazo

```bash
docker compose exec -T app php artisan about
docker compose exec -T app php artisan outbox:health
docker compose exec -T app php artisan backup:run
curl -sI https://<dominio>/admin | grep -iE 'strict-transport-security|content-security-policy|x-frame-options'
```
