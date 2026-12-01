<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega identidad estable de cliente (customer_id) al envío. Propagada desde commerce al crear el envío,
 * habilita la restricción de vehículo dedicado por corporativo (OLA 1.2) y la identidad de cliente B2B
 * en OLA 4. Nullable: pedidos antiguos y sin cuenta de cliente siguen operando.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('shipments', 'customer_id')) {
            return;
        }

        Schema::table('shipments', static function (Blueprint $table): void {
            $table->uuid('customer_id')->nullable()->after('customer_name')->index();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', static function (Blueprint $table): void {
            $table->dropColumn('customer_id');
        });
    }
};
