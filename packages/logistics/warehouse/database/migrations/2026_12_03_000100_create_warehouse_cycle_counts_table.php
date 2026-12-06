<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de conteos cíclicos (F10.2): la lectura física de un SKU en una ubicación frente a la cantidad
 * del sistema, con su diferencia (`delta`). Aditiva e idempotente. PK UUID v7 (texto).
 *
 * Es la traza de AUDITORÍA del conteo: se registra SIEMPRE, aunque no haya diferencia. El ajuste del
 * inventario (cuando `delta != 0`) lo lleva el ledger `warehouse_stock_movements`; esta tabla no toca la
 * cantidad por ubicación, solo deja constancia del conteo.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_cycle_counts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('node_id');
            $table->uuid('location_id');
            $table->string('sku');
            // Cantidad del sistema al momento del conteo, cantidad contada y su diferencia (contada − sistema).
            $table->bigInteger('system_quantity');
            $table->bigInteger('counted_quantity');
            $table->bigInteger('delta');
            // Quién contó (identificador libre del operario), opcional.
            $table->string('counted_by')->nullable();
            $table->timestampTz('counted_at');
            $table->timestamps();

            // "¿Qué conté de este SKU en este nodo?" (base del cruce de reconciliación por nodo/SKU).
            $table->index(['node_id', 'sku'], 'warehouse_cycle_counts_node_sku_idx');
            // Historial por ubicación en el tiempo.
            $table->index(['location_id', 'counted_at'], 'warehouse_cycle_counts_location_counted_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
