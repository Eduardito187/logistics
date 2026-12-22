<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Índice compuesto `(aggregate_type, aggregate_id, created_at)` para el EVENT LOG de negocio consultable
 * (D4): el timeline inmutable de UNA entidad (pedido / envío / vehículo) se lee del outbox filtrando por
 * `(aggregate_type, aggregate_id)` y ordenando por `created_at`.
 *
 * Sin este índice, la consulta del timeline escanearía TODA la tabla particionada (hoy `outbox_messages`
 * acumula TODOS los eventos de dominio de la plataforma): el índice existente `(aggregate_id)` por sí solo
 * no cubre ni el filtro por tipo ni el orden cronológico. Con el compuesto, Postgres resuelve filtro + orden
 * desde el índice (index-only range scan) y, por el particionado por `created_at`, poda particiones.
 *
 * Aditiva e idempotente: `IF NOT EXISTS` + nombre canónico estable + guardia `indexExists()`. No toca
 * columnas. Creado SOBRE EL PADRE particionado para que Postgres lo propague a cada partición hoja
 * (CREATE INDEX en el padre particionado se hereda en PG 11+); también válido si la tabla es plana.
 * Solo PostgreSQL.
 */
return new class extends Migration
{
    private const INDEX_NAME = 'outbox_messages_entity_timeline_index';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Guardia extra de idempotencia (además del IF NOT EXISTS): si ya existe, no hacemos nada.
        if ($this->indexExists()) {
            return;
        }

        DB::statement(
            'CREATE INDEX IF NOT EXISTS '.self::INDEX_NAME.' '
            .'ON outbox_messages (aggregate_type, aggregate_id, created_at)',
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
