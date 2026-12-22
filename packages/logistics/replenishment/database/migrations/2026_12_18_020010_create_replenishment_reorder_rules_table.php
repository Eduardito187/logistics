<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const string TABLE = 'replenishment_reorder_rules';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // SKU a vigilar (puente 1:1 con el catálogo, nunca un UUID).
            $table->string('sku');
            // Nodo (tienda/CD de network) que se quiere mantener abastecido de este SKU.
            $table->uuid('node_id');
            // Punto de reorden (mínimo): si el disponible real cae a o por debajo, se sugiere reponer.
            $table->integer('reorder_point');
            // Nivel objetivo (máximo): hasta dónde reponer; cantidad sugerida = objetivo − disponible.
            $table->integer('reorder_up_to');
            // Nodo de origen OPCIONAL de la reposición (el CD que surte). Null = CD por defecto configurable.
            $table->uuid('origin_node_id')->nullable();
            // Solo las reglas activas participan de la corrida automática.
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Una sola regla por SKU y nodo a reponer.
            $table->unique(['sku', 'node_id']);
            $table->index(['active', 'node_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
