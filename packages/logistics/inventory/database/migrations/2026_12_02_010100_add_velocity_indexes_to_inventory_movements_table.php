<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Velocity / ABC (ola I, F3): índices para la agregación de salidas del ledger `inventory_movements`.
 *
 * La consulta de velocidad barre los movimientos `picked` en un rango de fechas, agregados por SKU
 * (y opcionalmente por almacén). Estos dos índices sostienen ese barrido a escala de millones de
 * asientos. Aditivo e idempotente: cada índice se crea solo si falta.
 */
return new class extends Migration
{
    private const TABLE = 'inventory_movements';

    private const SKU_TIME_INDEX = 'inventory_movements_sku_time_idx';

    private const TYPE_TIME_INDEX = 'inventory_movements_type_time_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        // Velocidad por SKU en un rango: agrupar salidas por sku filtrando por fecha.
        if (!Schema::hasIndex(self::TABLE, self::SKU_TIME_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->index(['sku', 'occurred_at'], self::SKU_TIME_INDEX);
            });
        }

        // Filtrar por tipo de movimiento (picked) acotando por fecha, antes de agrupar.
        if (!Schema::hasIndex(self::TABLE, self::TYPE_TIME_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->index(['movement_type', 'occurred_at'], self::TYPE_TIME_INDEX);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (Schema::hasIndex(self::TABLE, self::SKU_TIME_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::SKU_TIME_INDEX);
            });
        }

        if (Schema::hasIndex(self::TABLE, self::TYPE_TIME_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::TYPE_TIME_INDEX);
            });
        }
    }
};
