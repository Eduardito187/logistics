<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transferencias de stock entre ubicaciones (W-004/W-089): movimiento origen→destino, inter-bin e inter-nodo,
 * atómico y de DOBLE ASIENTO en el ledger. Aditiva e idempotente (hasTable).
 *
 * Esta tabla es el registro de cabecera de cada transferencia y la clave de IDEMPOTENCIA: `transfer_ref` es
 * ÚNICO, así un reintento del mismo traspaso no mueve stock dos veces. Los dos asientos del ledger (salida en
 * el origen, entrada en el destino) comparten ese `transfer_ref` en su columna `ref` para auditarse juntos.
 *
 * PK UUID v7 (texto). El actor del token queda auditado cuando el endpoint lo inyecta.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_stock_transfers';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Referencia de la transferencia: clave de idempotencia (un `transfer_ref` = un traspaso).
            $table->string('transfer_ref');
            $table->uuid('origin_location_id');
            $table->uuid('origin_node_id');
            $table->uuid('destination_location_id');
            $table->uuid('destination_node_id');
            $table->string('sku');
            $table->string('lot')->nullable();
            $table->string('serial')->nullable();
            $table->unsignedBigInteger('qty');
            $table->string('actor_id')->nullable();
            $table->string('actor_type', 16)->nullable();
            $table->timestampTz('occurred_at');

            $table->unique('transfer_ref', 'warehouse_stock_transfers_ref_unique');
            $table->index(['origin_node_id', 'sku'], 'warehouse_stock_transfers_origin_sku_idx');
            $table->index(['destination_node_id', 'sku'], 'warehouse_stock_transfers_dest_sku_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
