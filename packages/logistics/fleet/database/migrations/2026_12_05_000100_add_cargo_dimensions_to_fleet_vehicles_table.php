<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dimensiones INTERIORES del cajón de carga del vehículo (L×A×H, en centímetros), para el empaque
 * volumétrico (F11.5, OLA VI). Son la medida útil del compartimento donde entran los bultos; permiten
 * al packer refinar con geometría en vez de degradar siempre a la heurística kg/m³.
 *
 * Aditiva, nullable e idempotente (guarda hasColumn): los vehículos ya registrados siguen válidos sin
 * medidas; cuando faltan, el empaque degrada a la heurística (comportamiento previo intacto).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('fleet_vehicles')) {
            return;
        }

        $addLength = !Schema::hasColumn('fleet_vehicles', 'cargo_length_cm');
        $addWidth = !Schema::hasColumn('fleet_vehicles', 'cargo_width_cm');
        $addHeight = !Schema::hasColumn('fleet_vehicles', 'cargo_height_cm');

        if (!$addLength && !$addWidth && !$addHeight) {
            return;
        }

        Schema::table('fleet_vehicles', static function (Blueprint $table) use ($addLength, $addWidth, $addHeight): void {
            if ($addLength) {
                $table->decimal('cargo_length_cm', 8, 2)->nullable();
            }
            if ($addWidth) {
                $table->decimal('cargo_width_cm', 8, 2)->nullable();
            }
            if ($addHeight) {
                $table->decimal('cargo_height_cm', 8, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('fleet_vehicles')) {
            return;
        }

        $existing = array_values(array_filter(
            ['cargo_length_cm', 'cargo_width_cm', 'cargo_height_cm'],
            static fn (string $column): bool => Schema::hasColumn('fleet_vehicles', $column),
        ));

        if ($existing !== []) {
            Schema::table('fleet_vehicles', static function (Blueprint $table) use ($existing): void {
                $table->dropColumn($existing);
            });
        }
    }
};
