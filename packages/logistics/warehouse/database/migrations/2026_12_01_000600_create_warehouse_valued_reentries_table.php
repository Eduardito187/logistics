<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reingresos valorizados a bodega (OLA 5.2): un activo devuelto/reparado que vuelve al stock de un nodo con
 * su valor ajustado (condición → factor → valor). Aditiva e idempotente. PK UUID v7 (texto).
 *
 * Es el "ledger de valor" aparte del inventario físico (`warehouse_location_inventory`): registra el VALOR
 * del reingreso para la liquidación de bodega, sin tocar la cantidad por ubicación. Importes en centavos
 * enteros (nunca float).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_valued_reentries';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('node_id');
            $table->string('sku');
            $table->unsignedBigInteger('quantity');
            // Condición del activo (código del catálogo configurable) y factor aplicado en puntos básicos.
            $table->string('condition_code');
            $table->unsignedInteger('factor_bp');
            // Valor base y ajustado en centavos enteros + moneda ISO 4217.
            $table->unsignedBigInteger('base_value_cents');
            $table->unsignedBigInteger('adjusted_value_cents');
            $table->string('currency', 3);
            // Origen del reingreso (p. ej. service_order + id de la orden) para trazabilidad e idempotencia.
            $table->string('source_type');
            $table->string('source_reference');
            // pending | liquidated. Liga a la liquidación que lo consumió (null mientras esté pendiente).
            $table->string('status')->default('pending');
            $table->uuid('liquidation_id')->nullable();
            $table->timestampTz('occurred_at');
            $table->timestamps();

            // Idempotencia del reactor: un mismo origen+SKU no genera dos reingresos.
            $table->unique(['source_type', 'source_reference', 'sku'], 'warehouse_valued_reentries_source_unique');
            // "¿Qué reingresos pendientes del nodo liquido en este período?" (lo que consume la liquidación).
            $table->index(['node_id', 'status', 'occurred_at'], 'warehouse_valued_reentries_node_status_idx');
            $table->index('liquidation_id', 'warehouse_valued_reentries_liquidation_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
