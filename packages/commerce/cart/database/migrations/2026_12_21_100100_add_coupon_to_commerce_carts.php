<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cupón del carrito (M3: promociones enganchadas al carrito/checkout). ADITIVA e idempotente (ver
 * memoria no-destructive-db-ops): columna nullable, no toca los carritos existentes. El DESCUENTO no se
 * persiste acá (se re-evalúa en cada lectura); solo se guarda el código de cupón elegido.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('commerce_carts', 'coupon_code')) {
            return;
        }

        Schema::table('commerce_carts', function (Blueprint $table): void {
            $table->string('coupon_code')->nullable()->after('currency');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('commerce_carts', 'coupon_code')) {
            return;
        }

        Schema::table('commerce_carts', function (Blueprint $table): void {
            $table->dropColumn('coupon_code');
        });
    }
};
