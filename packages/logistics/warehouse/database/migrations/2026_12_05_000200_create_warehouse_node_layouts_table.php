<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Envolvente espacial del nodo para el gemelo 3D (OLA VI, F11.1): un layout por nodo con sus dimensiones
 * exteriores (ancho, fondo, alto) en METROS y, opcional, el punto de salida/muelle (exit_x, exit_y) que el
 * slotting usa como origen para medir la distancia de cada bin a la salida.
 *
 * Aditiva e idempotente (hasTable). La PK es el propio node_id (un layout por nodo). Sin FK dura al nodo
 * (contexto desacoplable a microservicio, como el resto del WMS).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_node_layouts';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            // El nodo (network) dueño del layout es la clave: un layout por nodo.
            $table->uuid('node_id')->primary();
            // Envolvente del almacén en metros.
            $table->decimal('width', 10, 3);
            $table->decimal('depth', 10, 3);
            $table->decimal('height', 10, 3);
            // Punto de salida/muelle (plano) para el slotting; opcional (todo o nada).
            $table->decimal('exit_x', 10, 3)->nullable();
            $table->decimal('exit_y', 10, 3)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
