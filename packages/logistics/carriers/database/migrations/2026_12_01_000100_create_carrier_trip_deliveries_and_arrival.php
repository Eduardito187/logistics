<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POD por envío del tercerizado (OLA 2.1) y llegada a la ciudad (OLA 2.2).
 *
 * ADITIVA e IDEMPOTENTE (regla del proyecto: nunca destructivo): la tabla se crea solo si no existe y las
 * columnas se agregan solo si faltan; re-correr en un entorno donde ya están no falla ni pisa datos.
 *
 * - `carrier_trip_deliveries`: evidencia + hora por envío entregado del viaje. PK compuesta (viaje, envío)
 *   → un envío no se entrega dos veces en el mismo viaje (idempotencia real por (trip_id, shipment_id)).
 * - `carrier_trips.arrived_at / arrived_by / destination_municipality`: hito de llegada a la ciudad a nivel
 *   viaje (no cierra el viaje). `arrived_by` como varchar: el id de usuario del admin es bigint, no uuid.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('carrier_trip_deliveries')) {
            Schema::create('carrier_trip_deliveries', function (Blueprint $table): void {
                $table->uuid('trip_id');
                $table->uuid('shipment_id');
                // URL de la foto de entrega (puede ser nula si el tercero no subió foto).
                $table->text('evidence_photo_url')->nullable();
                // Id de la evidencia en el store de evidencias (opcional).
                $table->string('evidence_id', 64)->nullable();
                // Hora de entrega elegida por el tercero (o la actual si no la indicó).
                $table->timestampTz('delivered_at');
                // Actor que registró la entrega (usuario transportadora u oficina).
                $table->string('actor_id', 64);
                $table->timestampTz('created_at')->nullable();

                $table->primary(['trip_id', 'shipment_id']);
                $table->index('shipment_id', 'carrier_trip_deliveries_shipment_id_index');
            });
        }

        if (Schema::hasTable('carrier_trips')) {
            Schema::table('carrier_trips', function (Blueprint $table): void {
                if (!Schema::hasColumn('carrier_trips', 'arrived_at')) {
                    $table->timestampTz('arrived_at')->nullable();
                }
                if (!Schema::hasColumn('carrier_trips', 'arrived_by')) {
                    $table->string('arrived_by', 64)->nullable();
                }
                if (!Schema::hasColumn('carrier_trips', 'destination_municipality')) {
                    $table->string('destination_municipality', 120)->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('carrier_trip_deliveries');

        if (Schema::hasTable('carrier_trips')) {
            Schema::table('carrier_trips', function (Blueprint $table): void {
                foreach (['arrived_at', 'arrived_by', 'destination_municipality'] as $column) {
                    if (Schema::hasColumn('carrier_trips', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
