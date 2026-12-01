<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vehículo dedicado a un cliente corporativo (OLA 1.2, D6): cuando se asigna un customer_id, el
 * planificador no puede mezclar envíos de otros clientes en ese camión. Nullable: solo los camiones
 * dedicados lo tienen; el resto opera sin restricción.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('fleet_vehicles', 'dedicated_customer_id')) {
            return;
        }

        Schema::table('fleet_vehicles', static function (Blueprint $table): void {
            $table->uuid('dedicated_customer_id')->nullable();
            $table->string('dedicated_customer_name', 180)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fleet_vehicles', static function (Blueprint $table): void {
            $table->dropColumn(['dedicated_customer_id', 'dedicated_customer_name']);
        });
    }
};
