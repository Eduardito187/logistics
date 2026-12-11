<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reservas de picking IDENTIFICABLES (W-002/W-088 · W-019/W-020/W-021). Aditiva e idempotente (hasTable).
 *
 * Hasta hoy una reserva sólo movía el contador agregado `reserved` del inventario por ubicación: anónima, no
 * idempotente y sin vencimiento. Esta tabla materializa cada reserva como un hecho de primera clase con su
 * referencia de pick (`pick_ref`, ÚNICA = idempotencia de reintentos), su referencia de orden/envío opcional
 * (`order_ref`), el inventario concreto contra el que reserva (`location_stock_id`), su estado de ciclo de
 * vida y su vencimiento (`expires_at`, TTL) para que el barrido libere el disponible de reservas abandonadas.
 *
 * PK UUID v7 (texto). El actor (device/user del token, memoria `scan-actor-from-sanctum-token`) queda
 * auditado cuando el endpoint lo inyecta. El contador `reserved` del inventario se mantiene consistente con
 * las reservas vivas: toda reserva/confirmación/liberación/expiración pasa también por el agregado LocationStock.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_pick_reservations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('node_id');
            $table->uuid('location_id');
            // Inventario concreto (fila `(ubicación, SKU, lote, serie)`) contra el que se reservó.
            $table->uuid('location_stock_id');
            $table->string('sku');
            // Dimensión de lote/serie de la reserva (null = stock sin seguimiento de lote).
            $table->string('lot')->nullable();
            $table->string('serial')->nullable();
            $table->unsignedBigInteger('qty');
            // Referencia del pick: clave de idempotencia (un `pick_ref` = una reserva).
            $table->string('pick_ref');
            // Referencia de orden/envío que cierra el ciclo con shipments/execution (opcional).
            $table->string('order_ref')->nullable();
            // active | confirmed | released | expired.
            $table->string('status', 16)->default('active');
            // Vencimiento (TTL): pasado este instante el barrido libera la reserva. Null = sin vencimiento.
            $table->timestampTz('expires_at')->nullable();
            // Actor del token (device/user) que originó la reserva, auditado cuando el endpoint lo inyecta.
            $table->string('actor_id')->nullable();
            $table->string('actor_type', 16)->nullable();
            $table->timestampTz('created_at');
            $table->timestampTz('resolved_at')->nullable();

            // Idempotencia por referencia de pick (un re-POST con el mismo pick_ref no duplica la reserva).
            $table->unique('pick_ref', 'warehouse_pick_reservations_pick_ref_unique');
            // Barrido de expiración: reservas vivas cuyo vencimiento ya pasó (status, expires_at).
            $table->index(['status', 'expires_at'], 'warehouse_pick_reservations_status_expiry_idx');
            // Reservas vivas de un inventario concreto (para auditar/cerrar por fila de stock).
            $table->index('location_stock_id', 'warehouse_pick_reservations_stock_idx');
            $table->index(['node_id', 'sku'], 'warehouse_pick_reservations_node_sku_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
