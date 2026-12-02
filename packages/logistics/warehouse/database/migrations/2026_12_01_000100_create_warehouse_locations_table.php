<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Maestro de ubicaciones de almacén del WMS propio (OLA 3.1). Aditiva e idempotente (hasTable).
 *
 * Una fila por ubicación física de un nodo (CD/tienda). El `code` legible es ÚNICO por nodo (índice único
 * compuesto `(node_id, code)`) para que el operador lo use sin ambigüedad. PK UUID v7 (texto).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_locations';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Nodo (network) dueño de la ubicación. Sin FK dura: contexto desacoplable a microservicio.
            $table->uuid('node_id');
            // Código legible único por nodo (p. ej. "A-01-03-B"): lo que el operador ve y escanea.
            $table->string('code', 64);
            // Ruta física desnormalizada para filtrar/buscar por zona/pasillo.
            $table->string('zone', 64);
            $table->string('aisle', 64)->nullable();
            $table->string('rack', 64)->nullable();
            $table->string('bin', 64)->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            // Clave natural: el código es único dentro de su nodo (no global).
            $table->unique(['node_id', 'code'], 'warehouse_locations_node_code_unique');
            // Buscar "las ubicaciones activas del nodo X" / "de la zona Z del nodo X".
            $table->index(['node_id', 'active'], 'warehouse_locations_node_active_idx');
            $table->index(['node_id', 'zone'], 'warehouse_locations_node_zone_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
