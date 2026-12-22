<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogo de reglas de negocio configurables (B7): «cuando evento X [con condición] entonces acción Y».
 * La condición y la acción se guardan como jsonb (forma primitiva, no objetos de dominio). Aditiva e
 * idempotente (guarda hasTable).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('rules_business_rules')) {
            return;
        }

        Schema::create('rules_business_rules', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            // Nombre EXACTO del evento del outbox que dispara la regla (p. ej. execution.delivery_failed).
            $table->string('trigger_event')->index();
            // Condición simple sobre el payload (campo/operador/valor/ventana), forma primitiva.
            $table->jsonb('condition');
            // Acción DECLARADA (tipo acotado + params). En esta ola solo se registra; nunca se ejecuta.
            $table->jsonb('action');
            // Orden de evaluación cuando varias reglas comparten disparador (mayor primero).
            $table->integer('priority')->default(0)->index();
            // Si la regla entra en evaluación. Activa NO significa ejecutar (ejecución off por flag).
            $table->boolean('active')->default(true)->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('rules_business_rules');
    }
};
