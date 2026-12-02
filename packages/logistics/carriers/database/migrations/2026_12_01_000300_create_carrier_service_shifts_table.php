<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Turnos de servicio de un transportista por municipio (OLA 2.3): qué turnos (del catálogo de capacity,
 * scope 'carrier') atiende el proveedor en cada municipio destino. Alimenta la validación de programación
 * de handoffs dentro de la ventana del tercero.
 *
 * ADITIVA e IDEMPOTENTE: la tabla se crea solo si no existe. PK compuesta (carrier, municipio, turno) → no
 * se repite un turno para el mismo transportista y municipio; índice por (carrier, municipio) para la
 * consulta "¿qué turnos atiende este transportista en este municipio?".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('carrier_service_shifts')) {
            return;
        }

        Schema::create('carrier_service_shifts', function (Blueprint $table): void {
            $table->uuid('carrier_id');
            $table->string('municipality', 120);
            // Id del turno en el catálogo de capacity (scope 'carrier').
            $table->string('shift_id', 64);
            $table->timestampTz('created_at')->nullable();

            $table->primary(['carrier_id', 'municipality', 'shift_id']);
            $table->index(['carrier_id', 'municipality'], 'carrier_service_shifts_carrier_municipality_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_service_shifts');
    }
};
