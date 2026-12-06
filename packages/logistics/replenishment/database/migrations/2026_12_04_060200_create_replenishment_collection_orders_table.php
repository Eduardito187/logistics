<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'replenishment_collection_orders';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Referencia humana correlativa (COL-000123), lo que se muestra; nunca el UUID. Única.
            $table->string('reference')->unique();
            // Puntos de recojo (VO PickupPoint) como JSONB: node_id, lat, lng, address.
            $table->jsonb('pickups')->default('[]');
            // Nodo de consolidación donde converge el recojo multi-origen. Sin FK dura: contexto extraíble.
            $table->uuid('consolidation_node_id')->index();
            // draft | dispatched | completed | cancelled
            $table->string('status')->index();
            // Vehículo asignado al despachar (nullable hasta entonces). Sin FK dura.
            $table->uuid('vehicle_id')->nullable();
            // Fecha de ejecución del recojo (nullable hasta despachar).
            $table->date('date')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
