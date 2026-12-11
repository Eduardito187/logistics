# Backups de la base — operación (Dismac logistics)

> **Un backup que nunca se restauró NO es un backup.** Por eso aquí todo backup se **verifica**
> (restaurándolo de verdad en una base descartable) y existe un **restore drill** periódico.

El backup respalda **solo la base PostgreSQL** (estructura completa + todos los datos). No incluye
archivos subidos (S3/MinIO), volúmenes, contenedores ni imágenes. Va **DIRECTO a Postgres**
(`DB_DIRECT_HOST`/`DB_DIRECT_PORT`), nunca por PgBouncer. Detalle del formato: `docs/backup-restore.md`
y la skill `.claude/skills/db-backup`.

## Comandos (dentro del contenedor `app`)

| Comando | Qué hace |
|---|---|
| `backup:create` | Genera un bundle `.tar` con `database.dump` (pg_dump custom) + `manifest.json` (estructura + conteo exacto de filas del mismo snapshot). |
| `backup:verify <bundle>` | Restaura el dump en una base **scratch** nueva (`<db>_verify_<ts>`), compara estructura y conteo contra el manifest y dropea la scratch SIEMPRE. Exit ≠0 ante cualquier diferencia. **No destructivo.** |
| `backup:restore <bundle>` | Restore REAL con swap (`_prev_`). Solo para recuperación o migración. |
| `backup:run` | **Orquestador para el scheduler**: `create` → `verify` → poda por retención. Exit ≠0 si create o verify fallan (y entonces NO poda). |
| `logistics:restore-drill [path]` | Simulacro NO destructivo: valida que el último dump existe, que `pg_restore --list` lo lee y que las tablas críticas están en el TOC. |

## Política de retención

- **Retención por defecto: 14 días** (`backup:run --keep-days=14`). El orquestador borra los bundles
  `logistics-*.tar` con más de N días, **salvo** el que acaba de crear, y **solo** si el backup del día se
  creó y verificó con éxito.
- Alinear con la retención del servicio Docker de respaldo (`BACKUP_RETENTION_DAYS`, default 14) si se usa
  ese camino (ver abajo). Subir a 30 días para cumplimiento si el volumen lo permite.
- `--keep-days=0` desactiva la poda (conservar todo).

## Dónde se guardan

- Directorio por defecto: `storage/app/backups` (override con `BACKUP_PATH`). Nombre:
  `logistics-<YYYYmmdd-HHMMSS>.tar`. Archivo de config: `config/backup.php`.
- **Importante**: `storage/app/backups` vive en el contenedor/volumen. Para durabilidad real, montar
  `BACKUP_PATH` en un volumen persistente **y** copiar los bundles fuera del host (otro disco / bucket
  S3-MinIO / almacenamiento externo). Un backup en el mismo disco que la base no sobrevive a la pérdida
  del disco.

## Automatización — snippet para el scheduler (lo integra el coordinador)

Registrar en `routes/console.php` (junto al bloque de `logistics:restore-drill` que ya existe). El
scheduler ya corre `schedule:work` en su propio servicio. **No editar `routes/console.php` desde este
trabajo** — este es el snippet exacto a pegar:

```php
// Backup diario automático: crea, VERIFICA (restore en base scratch) y poda por retención (14 días).
// Un backup que nunca se restauró no es un backup: por eso backup:run siempre verifica. Si falla,
// el exit !=0 queda en el log y dispara la alerta. Corre a las 03:00, antes del restore drill semanal.
Schedule::command('backup:run --keep-days=14')
    ->dailyAt('03:00')
    ->onOneServer()
    ->withoutOverlapping()
    ->runInBackground();
```

El **restore drill semanal** ya está programado (domingos 04:00, `logistics:restore-drill`). Entre ambos:
cada día se crea y se verifica un backup; cada semana se revalida además el dump más reciente de forma
independiente.

## Procedimiento de "restore drill" (simulacro de restauración)

Objetivo: probar que un bundle se puede restaurar **de verdad**, sin tocar la base de producción.

### Opción A — verificación completa (restaura en base scratch y compara)

```bash
# Toma el bundle más reciente (o pasá la ruta exacta).
docker compose exec -T app php artisan backup:verify storage/app/backups/logistics-<ts>.tar
```

Qué hace: desempaqueta, valida el `sha256` del dump, crea una base `<db>_verify_<ts>` (TEMPLATE
`template0`), restaura ahí, compara estructura + conteo de filas contra el manifest y **dropea la scratch
siempre** (también si algo falla). Exit 0 = backup restaurable y fiel.

### Opción B — drill rápido (sin restaurar, valida formato y TOC)

```bash
docker compose exec -T app php artisan logistics:restore-drill
```

Verifica que el archivo existe, que `pg_restore --list` lo lee (formato no corrupto) y que las tablas
críticas aparecen en el TOC (`users`, `shipments`, `outbox_messages`, etc.). Más barato que la Opción A;
úsese como latido frecuente, con la Opción A como prueba fuerte.

### Opción C — restore REAL a una base descartable (ensayo manual del procedimiento de recuperación)

Para ensayar el `backup:restore` sin arriesgar producción, restaurar contra un **servidor/base de
prueba** (nunca la de desarrollo ni la de producción):

```bash
# Apuntar la conexión a un Postgres descartable (host/puerto de prueba) y restaurar ahí.
docker compose exec -T app php artisan backup:restore storage/app/backups/logistics-<ts>.tar \
  --host=<postgres-descartable> --port=5432
# Luego validar el conteo de filas de un par de tablas críticas y DROPEAR la base de prueba.
```

> NUNCA correr `backup:restore` apuntando a la base de desarrollo o producción como ensayo. Regla dura
> del proyecto: nada de operaciones destructivas sobre la base real (memoria `no-destructive-db-ops`).

## Camino alternativo: servicio Docker `pg-backup`

Existe un servicio de backup automático en Docker (perfil `backup`, **desactivado por defecto**):
`docker compose --profile backup up -d pg-backup`. Usa `BACKUP_CRON` (default `0 3 * * *`),
`BACKUP_RETENTION_DAYS` y `BACKUP_MAX_AGE_HOURS` (queda *unhealthy* si el último backup validado tiene más
de 26 h). Ver `.docker/backups/README.md`. Elegir **uno** de los dos caminos (scheduler de la app con
`backup:run`, o el servicio `pg-backup`) para no duplicar backups.

## Checklist de verificación

- ☐ `backup:run` termina con código 0 (crea + verifica + poda).
- ☐ El bundle más reciente existe en `BACKUP_PATH` y su tamaño es razonable.
- ☐ `logistics:restore-drill` pasa (formato y tablas críticas).
- ☐ Los bundles se copian a un almacenamiento FUERA del host de la base.
- ☐ El drill semanal y el backup diario están programados y verdes en el log del scheduler.
