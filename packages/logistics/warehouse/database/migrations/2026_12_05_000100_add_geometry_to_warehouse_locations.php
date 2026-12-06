<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Capa espacial del maestro de ubicaciones (OLA VI, F11.1): posición (x, y, z) y tamaño del bin (w, d, h) en
 * METROS, más la capacidad del bin (peso y volumen máximos). Alimenta el gemelo 3D del admin y el slotting.
 *
 * Aditiva e idempotente: solo agrega las columnas nullable que falten (guardas hasTable/hasColumn); no toca
 * datos existentes ni rompe `create()` del agregado (la geometría es opcional).
 */
return new class extends Migration
{
    private const string TABLE = 'warehouse_locations';

    public function up(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $columns = [
            'pos_x' => !Schema::hasColumn(self::TABLE, 'pos_x'),
            'pos_y' => !Schema::hasColumn(self::TABLE, 'pos_y'),
            'pos_z' => !Schema::hasColumn(self::TABLE, 'pos_z'),
            'dim_w' => !Schema::hasColumn(self::TABLE, 'dim_w'),
            'dim_d' => !Schema::hasColumn(self::TABLE, 'dim_d'),
            'dim_h' => !Schema::hasColumn(self::TABLE, 'dim_h'),
            'max_weight_kg' => !Schema::hasColumn(self::TABLE, 'max_weight_kg'),
            'max_volume_m3' => !Schema::hasColumn(self::TABLE, 'max_volume_m3'),
            'level' => !Schema::hasColumn(self::TABLE, 'level'),
        ];

        if (!in_array(true, $columns, true)) {
            return;
        }

        Schema::table(self::TABLE, function (Blueprint $table) use ($columns): void {
            // Posición del bin dentro de la envolvente del nodo (metros).
            if ($columns['pos_x']) {
                $table->decimal('pos_x', 10, 3)->nullable();
            }
            if ($columns['pos_y']) {
                $table->decimal('pos_y', 10, 3)->nullable();
            }
            if ($columns['pos_z']) {
                $table->decimal('pos_z', 10, 3)->nullable();
            }
            // Tamaño del bin (metros): ancho, fondo, alto.
            if ($columns['dim_w']) {
                $table->decimal('dim_w', 10, 3)->nullable();
            }
            if ($columns['dim_d']) {
                $table->decimal('dim_d', 10, 3)->nullable();
            }
            if ($columns['dim_h']) {
                $table->decimal('dim_h', 10, 3)->nullable();
            }
            // Capacidad del bin: peso (kg) y volumen (m³) máximos.
            if ($columns['max_weight_kg']) {
                $table->decimal('max_weight_kg', 10, 3)->nullable();
            }
            if ($columns['max_volume_m3']) {
                $table->decimal('max_volume_m3', 12, 4)->nullable();
            }
            // Nivel de estantería (opcional): piso físico del bin para agrupar en el visor.
            if ($columns['level']) {
                $table->smallInteger('level')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable(self::TABLE)) {
            return;
        }

        $existing = array_values(array_filter(
            ['pos_x', 'pos_y', 'pos_z', 'dim_w', 'dim_d', 'dim_h', 'max_weight_kg', 'max_volume_m3', 'level'],
            static fn (string $column): bool => Schema::hasColumn(self::TABLE, $column),
        ));

        if ($existing !== []) {
            Schema::table(self::TABLE, function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
