<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liquidaciones de bodega (OLA 5.2): agrupan los reingresos valorizados de un nodo en un período y guardan
 * su valor total ajustado. Aditiva e idempotente. PK UUID v7 (texto). Importes en centavos enteros.
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_liquidations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('node_id');
            // Referencia legible de la liquidación (única por nodo).
            $table->string('reference');
            $table->date('period_start');
            $table->date('period_end');
            // open | confirmed.
            $table->string('status')->default('open');
            $table->unsignedInteger('item_count')->default(0);
            $table->unsignedBigInteger('total_value_cents')->default(0);
            $table->string('currency', 3)->default('BOB');
            $table->timestampTz('confirmed_at')->nullable();
            $table->timestamps();

            $table->unique(['node_id', 'reference'], 'warehouse_liquidations_node_reference_unique');
            // Listado por nodo, más recientes primero (UUID v7 = orden temporal de alta).
            $table->index(['node_id', 'id'], 'warehouse_liquidations_node_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
