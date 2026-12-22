<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de auditoría APPEND-ONLY del evaluador en modo simulación (dry-run): por cada (regla, evento)
 * deja una traza de si matcheó, qué acción HARÍA y si HABRÍA ejecutado. Clave única (rule_id, event_id)
 * para idempotencia ante la reentrega at-least-once del outbox. Aditiva e idempotente.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rules_evaluations')) {
            return;
        }

        Schema::create('rules_evaluations', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('rule_id')->index();
            // Nombre de la regla al momento de evaluar (desnormalizado: la traza sobrevive si se borra la regla).
            $table->string('rule_name');
            // Identidad del evento del outbox evaluado (event_id); clave de idempotencia junto a rule_id.
            $table->uuid('event_id');
            $table->string('event_name')->index();
            $table->boolean('matched');
            // Lo que HARÍA: flag RULES_ENGINE_EXECUTE activo Y regla activa Y matcheó. Puramente informativo.
            $table->boolean('would_execute');
            // Acción simulada (tipo acotado) y sus params; null si no matcheó.
            $table->string('simulated_action')->nullable();
            $table->jsonb('simulated_action_params')->nullable();
            // Momento de la evaluación. timestamptz; el mapper escribe/lee texto ATOM (evita desfase de casts).
            $table->timestampTz('evaluated_at');
            $table->timestamps();

            $table->unique(['rule_id', 'event_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules_evaluations');
    }
};
