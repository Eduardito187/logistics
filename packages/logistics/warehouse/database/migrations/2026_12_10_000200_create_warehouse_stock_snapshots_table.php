<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Snapshots DIARIOS de saldo por `(node_id, location_id, sku)` para el time-travel del gemelo 3D (W-030).
 * Aditiva e idempotente (hasTable).
 *
 * Reconstruir la ocupación a una fecha sumando el ledger completo `warehouse_stock_movements` <= fecha no escala
 * (lee millones de asientos). En su lugar, un barrido diario materializa, por cada ubicación/SKU con
 * movimientos hasta el cierre del día, el saldo acumulado EXACTO (suma de deltas con `occurred_at` dentro de
 * ese día o anteriores). El lado de lectura reconstruye entonces el saldo a un instante T como:
 *
 *     saldo(T) = snapshot(D*) + Σ deltas con D* < occurred_at <= T
 *
 * donde D* es el snapshot diario más reciente cuyo cierre de día es <= T. Así el escaneo del ledger queda
 * acotado al tramo posterior al último snapshot (≈ un día), no al historial completo. El resultado es
 * numéricamente IDÉNTICO a sumar el ledger completo (el snapshot es la suma exacta hasta su corte).
 *
 * `balance` es con signo (los deltas netos pueden ser cualquier entero); el lado de lectura ya recorta a
 * saldo >= 0 para la ocupación visible.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_stock_snapshots';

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
            // Día del corte (cierre de ese día): el saldo acumula cada `occurred_at` <= fin de este día.
            $table->date('snapshot_date');
            // Saldo acumulado EXACTO hasta el corte. Con signo por robustez (deltas netos).
            $table->bigInteger('balance');
            $table->timestamps();

            // Un saldo por (ubicación, SKU, día): el barrido hace upsert idempotente sobre esta clave.
            $table->unique(
                ['node_id', 'location_id', 'sku', 'snapshot_date'],
                'warehouse_stock_snapshots_natural_unique',
            );
            // Reconstrucción: "el snapshot más reciente del nodo con corte <= fecha" y sus filas.
            $table->index(['node_id', 'snapshot_date'], 'warehouse_stock_snapshots_node_date_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
