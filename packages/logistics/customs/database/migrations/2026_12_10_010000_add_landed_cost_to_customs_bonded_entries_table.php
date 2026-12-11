<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ADITIVA e idempotente (regla "works on fresh docker"): suma a la entrada en depósito transitorio los
 * gastos de CABECERA de la importación (flete/seguro/despacho/almacenaje, en centavos) que se prorratean
 * al nacionalizar para armar el landed cost (I-001/I-002/I-089/I-090), y el vínculo explícito a la orden
 * de compra de procurement que la originó (I-081). Todos nullable/default: las entradas existentes quedan
 * con gastos en cero (landed cost = costo crudo, igual que antes).
 */
return new class extends Migration
{
    private const string TABLE = 'customs_bonded_entries';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (!Schema::hasColumn(self::TABLE, 'freight_cents')) {
                // Flete internacional (entra al CIF), en centavos.
                $table->bigInteger('freight_cents')->default(0)->after('incoterm');
            }
            if (!Schema::hasColumn(self::TABLE, 'insurance_cents')) {
                // Seguro internacional (entra al CIF), en centavos.
                $table->bigInteger('insurance_cents')->default(0)->after('freight_cents');
            }
            if (!Schema::hasColumn(self::TABLE, 'clearance_cents')) {
                // Gastos de despacho aduanero (NO entra al CIF; sí al landed cost), en centavos.
                $table->bigInteger('clearance_cents')->default(0)->after('insurance_cents');
            }
            if (!Schema::hasColumn(self::TABLE, 'storage_cents')) {
                // Almacenaje en depósito (NO entra al CIF; sí al landed cost), en centavos.
                $table->bigInteger('storage_cents')->default(0)->after('clearance_cents');
            }
            if (!Schema::hasColumn(self::TABLE, 'purchase_order_id')) {
                // OC de importación de procurement que originó la entrada (sin FK dura: contexto extraíble).
                // El índice se crea junto a la columna (idempotencia I-040/I-081: deduplica la apertura por OC).
                $table->uuid('purchase_order_id')->nullable()->after('purchase_order_number');
                $table->index('purchase_order_id', 'customs_bonded_entries_purchase_order_id_index');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table): void {
            if (Schema::hasColumn(self::TABLE, 'purchase_order_id')) {
                $table->dropIndex('customs_bonded_entries_purchase_order_id_index');
            }
            foreach (['freight_cents', 'insurance_cents', 'clearance_cents', 'storage_cents', 'purchase_order_id'] as $column) {
                if (Schema::hasColumn(self::TABLE, $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
