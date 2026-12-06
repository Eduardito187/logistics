<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * COD (contra entrega) acumulado por el transportista en su liquidación (OLA IV, carriers).
 *
 * Aditiva e idempotente (regla del proyecto: nunca destructivo): cada columna se agrega solo si no existe.
 *
 * - `cod_collected_cents`: total cobrado por el tercerizado, en centavos (bigint para no toparse en escala).
 *   Es INFORMATIVO/para netear: NO reemplaza `amount_cents` (lo adeudado declarado). Arranca en 0.
 * - `cod_delivery_ids`: lista jsonb de ids de entregas cuyo COD ya se aplicó. Es la clave de idempotencia
 *   (una reentrega del outbox no suma dos veces). Se eligió una columna jsonb en la MISMA fila —en vez de
 *   una tabla aparte— por ser lo más simple y consistente: se escribe/lee atómicamente con la liquidación,
 *   sobrevive a la reconstitución del agregado y no agrega joins ni otra tabla que mantener.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carrier_settlements', function (Blueprint $table): void {
            if (!Schema::hasColumn('carrier_settlements', 'cod_collected_cents')) {
                $table->bigInteger('cod_collected_cents')->default(0);
            }
            if (!Schema::hasColumn('carrier_settlements', 'cod_delivery_ids')) {
                $table->jsonb('cod_delivery_ids')->default('[]');
            }
        });
    }

    public function down(): void
    {
        Schema::table('carrier_settlements', function (Blueprint $table): void {
            if (Schema::hasColumn('carrier_settlements', 'cod_collected_cents')) {
                $table->dropColumn('cod_collected_cents');
            }
            if (Schema::hasColumn('carrier_settlements', 'cod_delivery_ids')) {
                $table->dropColumn('cod_delivery_ids');
            }
        });
    }
};
