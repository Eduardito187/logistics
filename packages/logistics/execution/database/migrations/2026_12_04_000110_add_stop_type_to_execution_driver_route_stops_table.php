<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tipo de parada de la ruta del chofer: entrega (por defecto, comportamiento histórico) o recojo. Una parada
 * de recojo lleva el comercio de origen (`pickup_node_id`) y el nodo donde se consolida lo levantado
 * (`consolidation_node_id`). ADITIVA e idempotente (guardas hasColumn); el default 'delivery' deja las
 * paradas existentes intactas.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execution_driver_route_stops', function (Blueprint $table): void {
            if (!Schema::hasColumn('execution_driver_route_stops', 'stop_type')) {
                $table->string('stop_type')->default('delivery')->index();
            }
            if (!Schema::hasColumn('execution_driver_route_stops', 'pickup_node_id')) {
                $table->uuid('pickup_node_id')->nullable();
            }
            if (!Schema::hasColumn('execution_driver_route_stops', 'consolidation_node_id')) {
                $table->uuid('consolidation_node_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('execution_driver_route_stops', function (Blueprint $table): void {
            foreach (['stop_type', 'pickup_node_id', 'consolidation_node_id'] as $column) {
                if (Schema::hasColumn('execution_driver_route_stops', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
