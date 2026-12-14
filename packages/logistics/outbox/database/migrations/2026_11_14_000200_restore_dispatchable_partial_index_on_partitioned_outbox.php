<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Restaura el índice PARCIAL despachable del outbox que el particionado por `created_at`
 * (2026_11_14_000100_partition_outbox_messages_by_created_at) dejó de recrear: esa migración solo
 * recrea el compuesto `(status, available_at)` (su línea 95) y su propio comentario confirma que el
 * parcial ya no existe. Aquí lo volvemos a crear SOBRE EL PADRE PARTICIONADO para que Postgres lo
 * propague a cada partición hoja (CREATE INDEX en el padre particionado se hereda en PG 11+).
 *
 * Consulta exacta que respalda (EloquentOutboxStore::pullBatch, con FOR UPDATE SKIP LOCKED + lease):
 *
 *     WHERE status IN ('pending','failed')  -- OutboxStatus::dispatchable()
 *       AND available_at <= :now
 *     ORDER BY available_at
 *     LIMIT :n
 *     FOR UPDATE SKIP LOCKED
 *
 * El compuesto `(status, available_at)` sirve a la consulta, pero indexa TODAS las filas, incluidas las
 * terminales (dispatched / dead_lettered), que a escala son la inmensa mayoría y solo crecen. El parcial
 * indexa ÚNICAMENTE las filas despachables y ordena por available_at: el relay escanea un índice compacto
 * que no se degrada al acumularse el histórico, y el SKIP LOCKED bajo múltiples workers obtiene justo las
 * candidatas, ya ordenadas. Por eso lo agregamos aunque el compuesto exista: se mantiene minúsculo al
 * excluir las filas terminales.
 *
 * Aditiva e idempotente: `IF NOT EXISTS` + nombre canónico estable (el mismo que usó la migración
 * original 2026_10_19_000100) para que Postgres no duplique el índice. Corre limpio en base fresca y en
 * base ya particionada. Solo PostgreSQL (único motor con índices parciales).
 */
return new class extends Migration
{
    private const INDEX_NAME = 'outbox_messages_dispatchable_index';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Guardia extra de idempotencia: si ya existe (base vieja no particionada que conservó el
        // parcial original), no hacemos nada. `IF NOT EXISTS` ya lo cubre; esto lo deja explícito.
        if ($this->indexExists()) {
            return;
        }

        // CREATE INDEX (no CONCURRENTLY) sobre el padre particionado: construye y propaga a todas las
        // particiones en una sola sentencia. Válido tanto si `outbox_messages` es particionada como si es
        // una tabla plana (en ese caso es un índice parcial normal).
        DB::statement(
            'CREATE INDEX IF NOT EXISTS '.self::INDEX_NAME.' '
            ."ON outbox_messages (available_at) WHERE status IN ('pending', 'failed')",
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS '.self::INDEX_NAME);
    }

    private function indexExists(): bool
    {
        return DB::selectOne(
            'SELECT 1 FROM pg_indexes WHERE indexname = ?',
            [self::INDEX_NAME],
        ) !== null;
    }
};
