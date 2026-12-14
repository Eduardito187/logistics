<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * Guardia de regresión: tras correr TODAS las migraciones, los índices "de escala" deben seguir
 * existiendo sobre los PADRES PARTICIONADOS. Dos migraciones de particionado (Ola 3) recrearon solo
 * los índices base/compuestos y DEJARON DE RECREAR dos índices críticos:
 *
 *   - outbox_messages: el índice PARCIAL despachable `(available_at) WHERE status IN ('pending','failed')`,
 *     que respalda el pull del relay (EloquentOutboxStore, FOR UPDATE SKIP LOCKED).
 *   - execution_scan_events: el COMPUESTO `(delivery_id, type, occurred_at)`, que respalda la traza en
 *     tránsito (VehicleRouteResource).
 *
 * Migraciones posteriores los restauran sobre el padre particionado. Este test vigila que no se vuelvan a
 * perder: si la tabla existe y el índice falta, FALLA. Si la tabla no existe (o no es pgsql), se omite sin
 * ruido para no romper entornos sin PostGIS/particionado.
 *
 * Consulta a `pg_indexes` por nombre de índice: en una tabla particionada, el índice del padre aparece ahí
 * con el `tablename` del padre (Postgres lo propaga a las hojas, pero el catálogo del padre lo lista).
 */
it('keeps the scale indexes on the partitioned parents after all migrations run', function (): void {
    if (DB::getDriverName() !== 'pgsql') {
        $this->markTestSkipped('Requiere PostgreSQL (base logistics_test).');
    }

    // [tabla, nombre de índice esperado sobre el padre]
    $expected = [
        ['outbox_messages', 'outbox_messages_dispatchable_index'],
        ['execution_scan_events', 'execution_scan_events_delivery_type_occurred_index'],
    ];

    $checked = 0;

    foreach ($expected as [$table, $indexName]) {
        if (!tableExistsInDb($table)) {
            // Entorno sin esta tabla: se omite esta aserción puntual, no todo el test.
            continue;
        }

        $index = DB::selectOne(
            'SELECT indexname FROM pg_indexes WHERE tablename = ? AND indexname = ?',
            [$table, $indexName],
        );

        expect($index)->not->toBeNull(
            "Falta el índice de escala `{$indexName}` sobre `{$table}`: una migración de particionado lo "
            .'dejó de recrear. Revisá la migración restauradora correspondiente.',
        );

        $checked++;
    }

    // Si ninguna de las dos tablas existe en este entorno, el test no aporta señal: se omite.
    if ($checked === 0) {
        $this->markTestSkipped('Ninguna de las tablas vigiladas existe en este entorno.');
    }
});

/**
 * ¿Existe la tabla (o tabla particionada) en el esquema actual? Cubre tanto relaciones normales como
 * padres particionados.
 */
function tableExistsInDb(string $table): bool
{
    return DB::selectOne(
        'SELECT 1 FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace '
        ."WHERE c.relname = ? AND c.relkind IN ('r', 'p') AND n.nspname = current_schema()",
        [$table],
    ) !== null;
}
