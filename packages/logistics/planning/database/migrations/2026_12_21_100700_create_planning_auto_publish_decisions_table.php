<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * BITÁCORA de decisiones de AUTO-PUBLICACIÓN (B1): una fila por plan propuesto evaluado en una corrida de
 * auto-publish, con si se publicó solo o quedó retenido, su score de confianza y el desglose de señales.
 * Fuente consultable para medir % de planes auto-publicados y su calidad (auto vs manual).
 *
 * Aditiva e idempotente: clave única (plan_id, plan_date) → re-evaluar el mismo plan el mismo día reemplaza
 * la última foto en vez de duplicar.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('planning_auto_publish_decisions')) {
            return;
        }

        Schema::create('planning_auto_publish_decisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('plan_id');
            $table->date('plan_date');
            $table->string('vehicle_id')->nullable();
            $table->boolean('published');
            // Ratios 0..1 (confianza calculada y umbral vigente en la corrida).
            $table->decimal('confidence', 5, 4);
            $table->decimal('min_confidence', 5, 4);
            // Desglose de señales (stops/vehicle/occupancy) y motivos de retención, en forma primitiva.
            $table->json('components');
            $table->json('reasons');
            $table->timestampTz('decided_at');
            $table->timestamps();

            // Idempotencia: una foto por plan por día.
            $table->unique(['plan_id', 'plan_date']);

            // Medición: % publicados por día, y series por fecha de decisión.
            $table->index(['plan_date', 'published']);
            $table->index('decided_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('planning_auto_publish_decisions');
    }
};
