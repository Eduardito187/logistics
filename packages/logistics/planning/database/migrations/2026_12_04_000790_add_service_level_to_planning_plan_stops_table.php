<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega a cada parada del plan su NIVEL DE SERVICIO (standard|express|same_day) y la prioridad numérica
 * derivada (0/1/2). Son datos denormalizados que viajan con la parada —como la foto legible del destino—
 * para que el plan y la ruta del chofer muestren qué entregas son urgentes sin reconsultar Envíos.
 *
 * Aditiva y retrocompatible: default 'standard' / 0, así las paradas existentes conservan el comportamiento
 * de siempre (sin prioridad). `priority` queda indexado para poder listar/ordenar las urgentes a escala.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('planning_plan_stops', function (Blueprint $table): void {
            $table->string('service_level')->default('standard')->after('address');
            $table->unsignedSmallInteger('priority')->default(0)->after('service_level');
            $table->index('priority');
        });
    }

    public function down(): void
    {
        Schema::table('planning_plan_stops', function (Blueprint $table): void {
            $table->dropIndex(['priority']);
            $table->dropColumn(['service_level', 'priority']);
        });
    }
};
