<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * OLA 4.2 (R8/D3): modalidad de TRANSPORTE por pedido/envío y referencia a la cuenta B2B.
 *
 *  - `transport_mode` (string, NOT NULL, default 'own_fleet'): own_fleet | third_party |
 *    customer_pickup_own_vehicle. Default por el que toda fila existente queda `own_fleet` (back-fill
 *    implícito): el B2C y los pedidos previos no cambian. Indexada para segmentar por modo a escala.
 *  - `business_account_id` (uuid, NULLABLE): la cuenta B2B (commerce/accounts) que originó el pedido;
 *    null = B2C. Indexada para listar/saldar por cuenta.
 *
 * Aditiva e idempotente: solo agrega columna/índice si no existen. Nunca migrate:fresh/wipe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', static function (Blueprint $table): void {
            if (!Schema::hasColumn('shipments', 'transport_mode')) {
                $table->string('transport_mode')->default('own_fleet')->index()->after('fulfillment_mode');
            }

            if (!Schema::hasColumn('shipments', 'business_account_id')) {
                $table->uuid('business_account_id')->nullable()->index()->after('customer_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', static function (Blueprint $table): void {
            foreach (['transport_mode', 'business_account_id'] as $column) {
                if (Schema::hasColumn('shipments', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
