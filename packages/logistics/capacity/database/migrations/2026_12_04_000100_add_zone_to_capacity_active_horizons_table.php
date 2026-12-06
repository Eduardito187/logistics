<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega la ZONA como eje alternativo del horizonte activo de cupos (F7-zonas): además del horizonte por
 * municipio (y el global), ahora puede haber un horizonte por zona. Aditivo y retrocompatible: las filas
 * de municipio/global existentes no se tocan.
 *
 * El alcance sigue siendo EXACTAMENTE uno: una fila es de municipio (municipality_id poblado), de zona
 * (zone_id poblado) o global (ambos null); municipio y zona nunca van juntos.
 *
 * Como una fila de zona tiene municipality_id NULL igual que la global, se recrea el índice único global
 * exigiendo que TAMBIÉN zone_id sea NULL (así sigue habiendo un único horizonte global), y se agrega un
 * índice único parcial por zona (un horizonte por zona).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('capacity_active_horizons', function (Blueprint $table): void {
            // NULL = la fila no es de zona (es de municipio o global); poblado = horizonte de esa zona
            // (UUID de coverage).
            $table->uuid('zone_id')->nullable()->after('municipality_id');
        });

        if (DB::getDriverName() === 'pgsql') {
            // Recrea el índice del único horizonte GLOBAL: global = municipio NULL y zona NULL (antes solo
            // exigía municipio NULL, lo que ahora chocaría con las filas de zona de municipio NULL).
            DB::statement('DROP INDEX IF EXISTS capacity_active_horizons_global_key');
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS capacity_active_horizons_global_key '
                .'ON capacity_active_horizons ((municipality_id IS NULL)) '
                .'WHERE municipality_id IS NULL AND zone_id IS NULL',
            );

            // Un único horizonte por zona: índice único parcial sobre zone_id (solo las filas de zona).
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS capacity_active_horizons_zone_key '
                .'ON capacity_active_horizons (zone_id) WHERE zone_id IS NOT NULL',
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS capacity_active_horizons_zone_key');
            DB::statement('DROP INDEX IF EXISTS capacity_active_horizons_global_key');
            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS capacity_active_horizons_global_key '
                .'ON capacity_active_horizons ((municipality_id IS NULL)) WHERE municipality_id IS NULL',
            );
        }

        Schema::table('capacity_active_horizons', function (Blueprint $table): void {
            $table->dropColumn('zone_id');
        });
    }
};
