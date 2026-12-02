<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Renglones de una lista de picking: un bulto físico por fila, con su producto (SKU + nombre) y la ubicación
 * del WMS de dónde recogerlo (nullable si el WMS todavía no ubicó ese SKU). `picked_at` marca el estado por
 * bulto (0.1): null = pendiente de recoger. Índice único (lista, bulto): un renglón por bulto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('execution_pick_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('pick_task_id')->index();
            $table->string('unit_id');
            $table->string('sku')->nullable();
            $table->string('product_name')->nullable();
            $table->string('location_id')->nullable();
            $table->string('location_code')->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->timestampTz('picked_at')->nullable();
            $table->timestamps();

            $table->unique(['pick_task_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('execution_pick_lines');
    }
};
