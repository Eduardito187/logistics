<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabla de listas de picking (OLA 3.2): qué recoger para un envío y de qué ubicación. PK uuid string no
 * incremental (UUID v7 del dominio). Una lista por envío (índice único en shipment_id). Los renglones (un
 * bulto por fila, con su producto y ubicación) viven en `execution_pick_lines`.
 *
 * `node_id` es string (no uuid) porque puede quedar vacío cuando el picking no se acota a un almacén.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('execution_pick_tasks', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('shipment_id');
            $table->string('node_id')->nullable();
            $table->string('status')->index();
            $table->timestampTz('opened_at');
            $table->timestampTz('closed_at')->nullable();
            $table->timestamps();

            $table->unique('shipment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('execution_pick_tasks');
    }
};
