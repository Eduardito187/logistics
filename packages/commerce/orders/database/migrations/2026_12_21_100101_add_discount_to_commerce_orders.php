<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Descuento de promociones CONGELADO en la orden al checkout (M3). ADITIVA e idempotente (ver memoria
 * no-destructive-db-ops): entero en centavos, default 0 para no alterar las órdenes existentes. Es el
 * monto aplicado en el momento del checkout; la orden NO re-evalúa promociones en lectura.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('commerce_orders', 'discount_cents')) {
            return;
        }

        Schema::table('commerce_orders', function (Blueprint $table): void {
            $table->integer('discount_cents')->default(0)->after('currency');
        });
    }

    public function down(): void
    {
        if (!Schema::hasColumn('commerce_orders', 'discount_cents')) {
            return;
        }

        Schema::table('commerce_orders', function (Blueprint $table): void {
            $table->dropColumn('discount_cents');
        });
    }
};
