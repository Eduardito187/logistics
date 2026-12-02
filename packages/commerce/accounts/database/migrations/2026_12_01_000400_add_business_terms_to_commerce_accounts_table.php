<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega las condiciones comerciales B2B a `commerce_accounts` (OLA 4.1): segmento (mayorista/corporativo),
 * término de pago y modalidad de transporte por defecto. Son columnas aditivas y nullable: una cuenta B2C
 * las deja en null (no es un cliente B2B) y los registros existentes siguen operando sin cambios.
 *
 * Se guardan como columnas sueltas (no JSON como las direcciones) porque son preferencias consultables/
 * filtrables que leen otros contextos (dedicación de camión OLA 1.2, modalidad por pedido OLA 4.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('commerce_accounts', static function (Blueprint $table): void {
            if (!Schema::hasColumn('commerce_accounts', 'business_segment')) {
                // wholesale | corporate (solo cuentas de empresa).
                $table->string('business_segment')->nullable()->index();
            }
            if (!Schema::hasColumn('commerce_accounts', 'payment_term')) {
                // prepaid | net_15 | net_30 | net_60.
                $table->string('payment_term')->nullable();
            }
            if (!Schema::hasColumn('commerce_accounts', 'default_transport_mode')) {
                // own_fleet | third_party | customer_pickup_own_vehicle.
                $table->string('default_transport_mode')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('commerce_accounts', static function (Blueprint $table): void {
            $table->dropColumn(['business_segment', 'payment_term', 'default_transport_mode']);
        });
    }
};
