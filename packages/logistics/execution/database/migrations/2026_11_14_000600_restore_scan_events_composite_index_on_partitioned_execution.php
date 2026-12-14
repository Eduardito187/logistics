<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Restaura el índice COMPUESTO `(delivery_id, type, occurred_at)` de `execution_scan_events` que el
 * particionado por `occurred_at` (2026_11_14_000100_partition_execution_scan_events_by_occurred_at)
 * dejó de recrear: esa migración solo recrea `delivery_id`, `unit_id`, el UNIQUE
 * `(idempotency_key, occurred_at)` y el BRIN de `occurred_at` — NO el compuesto. Aquí lo volvemos a crear
 * SOBRE EL PADRE PARTICIONADO para que Postgres lo propague a cada partición hoja (CREATE INDEX en el
 * padre particionado se hereda en PG 11+).
 *
 * Consulta caliente que respalda (VehicleRouteResource, traza en tránsito de una ruta):
 *
 *     WHERE delivery_id IN (...)
 *       AND type = 'in_transit'
 *     ORDER BY occurred_at
 *
 * El índice simple de `delivery_id` no acota por `type` ni entrega el orden por `occurred_at`; este
 * compuesto sí: filtra, acota por tipo y devuelve las filas ya ordenadas sin sort adicional.
 *
 * Aditiva e idempotente: `IF NOT EXISTS` + nombre canónico estable (el mismo que usó la migración
 * original 2026_10_19_000200) para que Postgres no duplique el índice. Corre limpio en base fresca y en
 * base ya particionada. Solo PostgreSQL.
 */
return new class extends Migration
{
    private const INDEX_NAME = 'execution_scan_events_delivery_type_occurred_index';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if ($this->indexExists()) {
            return;
        }

        // CREATE INDEX (no CONCURRENTLY) sobre el padre particionado: construye y propaga a todas las
        // particiones en una sola sentencia. Válido tanto si la tabla es particionada como si es plana.
        DB::statement(
            'CREATE INDEX IF NOT EXISTS '.self::INDEX_NAME.' '
            .'ON execution_scan_events (delivery_id, type, occurred_at)',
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
