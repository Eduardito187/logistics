<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Dimensión LOTE / SERIE / VENCIMIENTO en el inventario por ubicación (W-003/W-087). Aditiva e idempotente
 * (hasColumn). Retrocompatible: las tres columnas son NULLABLE; el stock sin seguimiento de lote (lo que
 * existe hoy) sigue viviendo como la fila con lote/serie NULOS.
 *
 * La clave natural deja de ser `(location_id, sku)` y pasa a `(location_id, sku, lote, serie)` para que un
 * mismo SKU pueda convivir en el mismo bin en varios lotes/series (p. ej. dos vencimientos distintos). Como
 * en PostgreSQL los NULL son distintos entre sí en un índice único —lo que permitiría dos filas sin lote
 * para el mismo (ubicación, SKU)— el índice se construye sobre `COALESCE(lote,'')` / `COALESCE(serie,'')`:
 * así se preserva EXACTAMENTE la vieja invariante (una sola fila sin lote por ubicación+SKU) y, a la vez, se
 * admiten múltiples filas con lote. El índice `(sku, expires_at)` sostiene el orden FEFO del plan de picking.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_location_inventory';

    private const string OLD_UNIQUE = 'warehouse_location_inventory_loc_sku_unique';

    private const string NEW_UNIQUE = 'warehouse_location_inventory_loc_sku_lot_unique';

    private const string FEFO_INDEX = 'warehouse_location_inventory_sku_expiry_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'lot')) {
                $table->string('lot')->nullable()->after('sku');
            }
            if (!Schema::hasColumn(self::TABLE, 'serial')) {
                $table->string('serial')->nullable()->after('lot');
            }
            if (!Schema::hasColumn(self::TABLE, 'expires_at')) {
                // Fecha de vencimiento del lote (sin hora): el día es la granularidad del FEFO.
                $table->date('expires_at')->nullable()->after('serial');
            }
        });

        // El cambio de la clave natural (y el índice FEFO por expresión) sólo se materializa en PostgreSQL,
        // el motor de la plataforma. En otros motores de prueba se conserva el índice simple existente.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Reemplaza la vieja unicidad `(location_id, sku)` por `(location_id, sku, COALESCE(lote,''),
        // COALESCE(serie,''))`. Primero suelta la constraint vieja (si existe) y luego crea la nueva (si no).
        DB::statement('ALTER TABLE '.self::TABLE.' DROP CONSTRAINT IF EXISTS '.self::OLD_UNIQUE);
        DB::statement(
            'CREATE UNIQUE INDEX IF NOT EXISTS '.self::NEW_UNIQUE.' ON '.self::TABLE
            ." (location_id, sku, COALESCE(lot, ''), COALESCE(serial, ''))",
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS '.self::FEFO_INDEX.' ON '.self::TABLE.' (sku, expires_at)',
        );
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS '.self::FEFO_INDEX);
            DB::statement('DROP INDEX IF EXISTS '.self::NEW_UNIQUE);
            // Restaura la unicidad simple para no dejar la tabla sin su invariante histórica.
            DB::statement(
                'ALTER TABLE '.self::TABLE.' ADD CONSTRAINT '.self::OLD_UNIQUE.' UNIQUE (location_id, sku)',
            );
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            foreach (['expires_at', 'serial', 'lot'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
