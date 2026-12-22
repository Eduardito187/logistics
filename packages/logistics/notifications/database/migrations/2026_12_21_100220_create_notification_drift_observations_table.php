<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Resumen observacional de divergencias de stock (drift) para el panel (B4). Una fila por (node_id,
 * drift_date): el barrido corre a lo sumo una vez por nodo y día, y la reentrega del outbox actualiza la
 * misma fila (upsert), no la duplica. Guarda la magnitud y la clasificación accionable/informativa.
 *
 * NO es un agregado de negocio: no ajusta stock; solo da visibilidad para el panel y la métrica de
 * falsos positivos. Aditiva e idempotente: solo crea la tabla si no existe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_drift_observations')) {
            return;
        }

        Schema::create('notification_drift_observations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('node_id');
            // Día del drift (YYYY-MM-DD): correlaciona la idempotencia por jornada, igual que el evento.
            $table->date('drift_date');
            $table->unsignedInteger('discrepancies')->default(0);
            $table->unsignedInteger('checked_skus')->default(0);
            // Proporción divergentes/revisados (0..1), para ordenar/ filtrar por severidad en el panel.
            $table->decimal('ratio', 6, 5)->default(0);
            $table->boolean('actionable')->default(false);
            // Marca de tiempo original del barrido (texto ISO tal como vino en el evento).
            $table->timestampTz('detected_at')->nullable();
            $table->timestamps();

            $table->unique(['node_id', 'drift_date']);
            // Para el panel: filtrar accionables recientes.
            $table->index(['actionable', 'drift_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_drift_observations');
    }
};
