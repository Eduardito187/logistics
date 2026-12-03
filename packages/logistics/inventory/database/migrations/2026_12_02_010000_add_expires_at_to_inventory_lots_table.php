<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FEFO (ola I): agrega la fecha de vencimiento del lote a `inventory_lots` y un índice para el orden
 * FEFO de picking (`expires_at ASC NULLS LAST, received_at ASC`). Aditivo e idempotente: solo agrega la
 * columna/índice si no existen, para poder reaplicarse sobre bases ya migradas sin romper el retail
 * (la columna es nullable; los SKUs sin vencimiento quedan en null y siguen comportándose FIFO).
 */
return new class extends Migration
{
    private const TABLE = 'inventory_lots';

    private const INDEX = 'inventory_lots_wh_sku_expires_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (!Schema::hasColumn(self::TABLE, 'expires_at')) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                // Fecha de vencimiento del lote (FEFO). Null = el SKU no vence (retail no perecedero).
                $table->timestamp('expires_at')->nullable()->after('received_at');
            });
        }

        if (!Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                // Orden FEFO por almacén/sku: barrer los lotes que vencen primero sin ordenar en memoria.
                $table->index(['warehouse_id', 'sku', 'expires_at'], self::INDEX);
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        if (Schema::hasIndex(self::TABLE, self::INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropIndex(self::INDEX);
            });
        }

        if (Schema::hasColumn(self::TABLE, 'expires_at')) {
            Schema::table(self::TABLE, function (Blueprint $table): void {
                $table->dropColumn('expires_at');
            });
        }
    }
};
