<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de aplicaciones de auto-slotting (B2): cierra el lazo del plan que hasta ahora solo sugería. Cada
 * fila es un movimiento de re-slotting YA APLICADO (ejecutado como put-away real vía `ApplySlottingMove`) y es,
 * a la vez, la CLAVE DE IDEMPOTENCIA y el REGISTRO DE LA MÉTRICA:
 *
 *   - `move_key` es ÚNICO (clave estable por propuesta: nodo|sku|origen|destino). Reaplicar la misma propuesta
 *     ve la fila y no mueve stock dos veces (lo garantiza `ApproveSlottingMoves`).
 *   - `distance_before_m` / `distance_after_m` / `gain_m` miden el ahorro (metros al frente de picking) del
 *     "antes/después"; sumados por nodo dan la ganancia medida del lazo (aceptación B2: ganancia > 0).
 *   - `source` distingue la aprobación humana (`manual`, por defecto) del auto-apply bajo umbral (`auto`).
 *   - `ref` correlaciona los dos asientos del ledger de inventario que generó el movimiento.
 *
 * Aditiva e idempotente (hasTable). PK UUID v7 (texto). Nunca ajusta stock: solo audita el reslot aplicado.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_slotting_applications';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Clave estable por propuesta (nodo|sku|origen|destino): idempotencia del reslot.
            $table->string('move_key');
            $table->string('node_id');
            $table->string('sku');
            $table->uuid('origin_location_id');
            $table->uuid('destination_location_id');
            $table->unsignedBigInteger('quantity');
            // Métrica antes/después: distancia a la salida (metros) y ganancia (metros ahorrados al frente).
            $table->decimal('distance_before_m', 10, 2)->nullable();
            $table->decimal('distance_after_m', 10, 2)->nullable();
            $table->decimal('gain_m', 10, 2)->default(0);
            // Confianza de la propuesta [0..1]: fracción del trayecto a la salida que elimina el movimiento.
            $table->decimal('confidence', 6, 4)->default(0);
            // Origen de la aplicación: `manual` (aprobación humana, por defecto) o `auto` (auto-apply bajo umbral).
            $table->string('source', 16)->default('manual');
            // Referencia que correlaciona los dos asientos del ledger de inventario del movimiento.
            $table->string('ref')->nullable();
            $table->timestampTz('applied_at');

            $table->unique('move_key', 'warehouse_slotting_applications_move_key_unique');
            $table->index(['node_id', 'applied_at'], 'warehouse_slotting_applications_node_applied_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
