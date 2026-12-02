<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger append-only de movimientos de inventario por ubicación. Aditiva e idempotente.
 *
 * Un asiento por cambio de cantidad: el alta al ubicar un producto (delta = cantidad inicial) y cada ajuste
 * posterior (delta positivo o negativo) con su motivo. Nunca se actualiza ni se borra: es la historia.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_stock_movements';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('location_stock_id');
            $table->uuid('location_id');
            $table->uuid('node_id');
            $table->string('sku');
            // Variación de cantidad: positiva (ingreso/alta) o negativa (salida/merma).
            $table->bigInteger('delta');
            $table->string('reason', 255);
            $table->timestampTz('occurred_at');
            $table->timestamps();

            $table->index(['location_stock_id', 'occurred_at'], 'warehouse_stock_movements_stock_time_idx');
            $table->index(['node_id', 'sku'], 'warehouse_stock_movements_node_sku_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
