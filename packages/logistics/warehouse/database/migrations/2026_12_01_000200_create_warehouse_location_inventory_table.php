<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario por ubicación: una fila por `(ubicación, SKU)` con su cantidad. Aditiva e idempotente.
 *
 * Es el lado de ESCRITURA del agregado LocationStock. El historial de movimientos vive en el ledger
 * `warehouse_stock_movements`; esta tabla guarda solo la cantidad vigente. PK UUID v7 (texto).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_location_inventory';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('location_id');
            // Nodo desnormalizado: buscar "de qué ubicación del nodo X recojo el SKU Y" sin join.
            $table->uuid('node_id');
            $table->string('sku');
            $table->unsignedBigInteger('quantity')->default(0);
            $table->timestamps();

            // Clave natural: un SKU tiene UNA fila de cantidad por ubicación.
            $table->unique(['location_id', 'sku'], 'warehouse_location_inventory_loc_sku_unique');
            // "¿De qué ubicaciones del nodo recojo este SKU?" (lo que consume 3.2 picking).
            $table->index(['node_id', 'sku'], 'warehouse_location_inventory_node_sku_idx');
            $table->index('location_id', 'warehouse_location_inventory_location_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
