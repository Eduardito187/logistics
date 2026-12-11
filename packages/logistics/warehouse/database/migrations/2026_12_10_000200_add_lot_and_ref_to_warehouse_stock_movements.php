<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dimensión LOTE / SERIE / VENCIMIENTO y referencia de correlación en el ledger de movimientos (W-003/W-087
 * y W-004/W-089). Aditiva e idempotente (hasColumn). Todas las columnas son NULLABLE: los movimientos
 * existentes (sin lote) quedan intactos.
 *
 * `ref` correlaciona los asientos de una misma operación lógica de alto nivel: los DOS asientos de una
 * transferencia (salida en el origen, entrada en el destino) comparten el mismo `transfer_ref`, y el asiento
 * de un pick confirmado puede llevar el `pick_ref` que lo originó. Así el ledger es auditable por operación,
 * no sólo por ubicación.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_stock_movements';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'lot')) {
                $table->string('lot')->nullable()->after('sku');
            }
            if (!Schema::hasColumn(self::TABLE, 'serial')) {
                $table->string('serial')->nullable()->after('lot');
            }
            if (!Schema::hasColumn(self::TABLE, 'expires_at')) {
                $table->date('expires_at')->nullable()->after('serial');
            }
            if (!Schema::hasColumn(self::TABLE, 'ref')) {
                // Referencia de la operación que originó el asiento (transfer_ref / pick_ref).
                $table->string('ref')->nullable()->after('reason');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            foreach (['ref', 'expires_at', 'serial', 'lot'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
