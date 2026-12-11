<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices de ESCALA para el ledger de movimientos (W-031/W-070). Aditiva e idempotente (hasIndex).
 *
 * El gemelo 3D y el time-travel agregan el ledger por nodo y por nodo+ubicación acotando por fecha
 * (`occurred_at`): la rotación suma las salidas de los últimos 30 días del nodo, el time-travel reconstruye
 * el saldo por ubicación hasta una fecha, y el snapshot diario corta por ventana de día. Sin estos índices
 * esas consultas hacen scan secuencial del ledger entero del nodo. Se agregan dos índices compuestos:
 *
 *  - `(node_id, occurred_at)`: ventanas temporales por nodo (rotación de 30 días, barrido del snapshot).
 *  - `(node_id, location_id, occurred_at)`: reconstrucción del saldo por ubicación hasta una fecha
 *    (time-travel y antigüedad FIFO), que filtra por nodo+ubicación y recorre por fecha.
 *
 * La cobertura de `physicalOnHandByNode` (suma por SKU del inventario vigente de un nodo) ya la da el índice
 * `warehouse_location_inventory_node_sku_idx (node_id, sku)` sobre `warehouse_location_inventory`
 * (filtra por node_id y agrupa por sku): no requiere índice nuevo.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_stock_movements';

    private const string NODE_TIME_IDX = 'warehouse_stock_movements_node_time_idx';

    private const string NODE_LOC_TIME_IDX = 'warehouse_stock_movements_node_loc_time_idx';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasIndex(self::TABLE, self::NODE_TIME_IDX)) {
                $table->index(['node_id', 'occurred_at'], self::NODE_TIME_IDX);
            }
            if (!Schema::hasIndex(self::TABLE, self::NODE_LOC_TIME_IDX)) {
                $table->index(['node_id', 'location_id', 'occurred_at'], self::NODE_LOC_TIME_IDX);
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (Schema::hasIndex(self::TABLE, self::NODE_TIME_IDX)) {
                $table->dropIndex(self::NODE_TIME_IDX);
            }
            if (Schema::hasIndex(self::TABLE, self::NODE_LOC_TIME_IDX)) {
                $table->dropIndex(self::NODE_LOC_TIME_IDX);
            }
        });
    }
};
